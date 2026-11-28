<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeliveryProblem;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;

class FulfilmentReportService
{
    /**
     * Generate role-safe Fulfilment & Delivery Report for Owner or Sales only.
     * Strictly forbids Technicians, cost prices, profit margins, and unmasked bank account details.
     * Never fabricates ETAs, on-time rates, or unconfirmed overdue thresholds.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function getReport(User $user, array $params = []): array
    {
        if (!$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            throw new AuthorizationException('Forbidden. Fulfilment reports require an active Owner or Sales account.');
        }

        $timezone = config('app.timezone', 'UTC');
        $reportTimezone = 'Africa/Lagos';
        $startDate = !empty($params['start_date'])
            ? Carbon::parse($params['start_date'], $reportTimezone)->startOfDay()
            : now($reportTimezone)->startOfMonth()->startOfDay();
        $endDate = !empty($params['end_date'])
            ? Carbon::parse($params['end_date'], $reportTimezone)->endOfDay()
            : now($reportTimezone)->endOfDay();

        $queryStart = $startDate->copy()->setTimezone($timezone);
        $queryEnd = $endDate->copy()->setTimezone($timezone);

        // Scope: Paid and post-paid orders verified within the period (or created in period if paid_at backfilled)
        $paidOrders = Order::query()
            ->whereIn('payment_status', [
                Order::PAYMENT_PAID,
                Order::PAYMENT_REFUNDED,
                Order::PAYMENT_PARTIALLY_REFUNDED,
            ])
            ->where(function ($q) use ($queryStart, $queryEnd) {
                $q->whereBetween('paid_at', [$queryStart, $queryEnd])
                    ->orWhere(function ($q2) use ($queryStart, $queryEnd) {
                        $q2->whereNull('paid_at')
                            ->whereBetween('created_at', [$queryStart, $queryEnd]);
                    });
            })
            ->with(['deliveryProblems'])
            ->get();

        $problemsInPeriod = DeliveryProblem::query()
            ->whereBetween('created_at', [$queryStart, $queryEnd])
            ->with('order:id,reference,fulfilment_type')
            ->get();

        $delayEventsInPeriod = OrderStatusHistory::query()
            ->where('status_type', 'delay')
            ->whereNotNull('delay_reason')
            ->whereBetween('created_at', [$queryStart, $queryEnd])
            ->get();

        $hasData = $paidOrders->isNotEmpty() || $problemsInPeriod->isNotEmpty() || $delayEventsInPeriod->isNotEmpty();

        // 1. Orders by fulfilment stage
        $stageBreakdown = [
            'processing' => $paidOrders->where('fulfilment_status', Order::FULFILMENT_PROCESSING)->count(),
            'picking' => $paidOrders->where('fulfilment_status', Order::FULFILMENT_PICKING)->count(),
            'packed' => $paidOrders->where('fulfilment_status', Order::FULFILMENT_PACKED)->count(),
            'ready' => $paidOrders->whereIn('fulfilment_status', [
                Order::FULFILMENT_READY,
                Order::FULFILMENT_READY_FOR_COLLECTION,
            ])->count(),
            'shipped' => $paidOrders->where('fulfilment_status', Order::FULFILMENT_SHIPPED)->count(),
            'delivered' => $paidOrders->where('fulfilment_status', Order::FULFILMENT_DELIVERED)->count(),
            'collected' => $paidOrders->where('fulfilment_status', Order::FULFILMENT_COLLECTED)->count(),
        ];

        $fulfilledCount = $stageBreakdown['delivered'] + $stageBreakdown['collected'];

        // 2. Turnaround averages (calculated strictly from non-null persisted timestamp pairs)
        $paidToDispatchedHours = $this->computeAverageHours(
            $paidOrders->where('fulfilment_type', 'delivery')
                ->filter(fn (Order $o) => $o->paid_at !== null && $o->dispatched_at !== null && $o->dispatched_at->gte($o->paid_at)),
            fn (Order $o) => $o->paid_at,
            fn (Order $o) => $o->dispatched_at
        );

        $dispatchedToDeliveredHours = $this->computeAverageHours(
            $paidOrders->where('fulfilment_type', 'delivery')
                ->filter(fn (Order $o) => $o->dispatched_at !== null && $o->delivered_at !== null && $o->delivered_at->gte($o->dispatched_at)),
            fn (Order $o) => $o->dispatched_at,
            fn (Order $o) => $o->delivered_at
        );

        // Ready for collection timestamp: prefer order column, fallback to status history entry
        $collectionOrders = $paidOrders->where('fulfilment_type', 'collection');
        $collectionOrderIds = $collectionOrders->pluck('id')->all();
        $readyHistoryMap = !empty($collectionOrderIds)
            ? OrderStatusHistory::whereIn('order_id', $collectionOrderIds)
                ->where('to_status', Order::FULFILMENT_READY_FOR_COLLECTION)
                ->orderBy('created_at', 'asc')
                ->get()
                ->groupBy('order_id')
                ->map(fn ($items) => $items->first()?->created_at)
            : collect();

        $paidToReadyForCollectionHours = $this->computeAverageHours(
            $collectionOrders->filter(function (Order $o) use ($readyHistoryMap) {
                $readyAt = $o->ready_for_collection_at ?? $readyHistoryMap->get($o->id);
                return $o->paid_at !== null && $readyAt !== null && Carbon::parse($readyAt)->gte($o->paid_at);
            }),
            fn (Order $o) => $o->paid_at,
            fn (Order $o) => Carbon::parse($o->ready_for_collection_at ?? $readyHistoryMap->get($o->id))
        );

        // 3. On-time vs Delayed Delivery (strictly against actual recorded ETA; never invented)
        $deliveredWithEta = $paidOrders->where('fulfilment_type', 'delivery')
            ->where('fulfilment_status', Order::FULFILMENT_DELIVERED)
            ->filter(fn (Order $o) => $o->delivered_at !== null && ($o->promised_eta !== null || $o->delay_new_eta !== null));

        $etaTrackedCount = $deliveredWithEta->count();
        $onTimeCount = 0;
        $lateCount = 0;

        foreach ($deliveredWithEta as $order) {
            // Original promised ETA if recorded; if delivered past promised ETA or had a recorded delay, treat conservatively
            $targetEta = $order->promised_eta ?? $order->delay_new_eta;
            if ($targetEta && $order->delivered_at->lte($targetEta) && $order->delayed_at === null) {
                $onTimeCount++;
            } else {
                $lateCount++;
            }
        }

        $onTimeRatePercent = $etaTrackedCount > 0
            ? round(($onTimeCount / $etaTrackedCount) * 100, 1)
            : null;

        // 4. Delayed orders & reason breakdown
        $delayedOrderIds = $paidOrders->filter(fn (Order $o) => $o->is_delayed || $o->delayed_at !== null)->pluck('id')
            ->merge($delayEventsInPeriod->pluck('order_id'))
            ->unique();
        $delayedOrdersCount = $delayedOrderIds->count();

        $reasonCounts = [
            'stock_picking' => 0,
            'courier_transport' => 0,
            'customer_unavailable' => 0,
            'weather_road' => 0,
            'other' => 0,
        ];

        foreach ($delayEventsInPeriod as $evt) {
            $r = (string) $evt->delay_reason;
            if (array_key_exists($r, $reasonCounts)) {
                $reasonCounts[$r]++;
            } elseif ($r !== '') {
                $reasonCounts['other']++;
            }
        }
        // Fallback if a test created an Order directly with delay_reason without an OrderStatusHistory event
        if ($delayEventsInPeriod->isEmpty() && $delayedOrdersCount > 0) {
            foreach ($paidOrders->filter(fn (Order $o) => $o->delay_reason !== null) as $o) {
                $r = (string) $o->delay_reason;
                if (array_key_exists($r, $reasonCounts)) {
                    $reasonCounts[$r]++;
                } else {
                    $reasonCounts['other']++;
                }
            }
        }

        // 5. Delivery problems by outcome / triage decision
        $problemOutcomes = [
            'redeliver' => $problemsInPeriod->where('triage_decision', DeliveryProblem::DECISION_REDELIVER)->count(),
            'replace' => $problemsInPeriod->where('triage_decision', DeliveryProblem::DECISION_REPLACE)->count(),
            'refund' => $problemsInPeriod->where('triage_decision', DeliveryProblem::DECISION_REFUND)->count(),
            'investigate' => $problemsInPeriod->where('triage_decision', DeliveryProblem::DECISION_INVESTIGATE)->count(),
            'unreviewed' => $problemsInPeriod->whereNull('triage_decision')->count(),
            'resolved_total' => $problemsInPeriod->whereIn('status', [DeliveryProblem::STATUS_RESOLVED, DeliveryProblem::STATUS_CLOSED])->count(),
            'open_total' => $problemsInPeriod->whereIn('status', DeliveryProblem::OPEN_STATUSES)->count(),
        ];

        // 6. Collection vs Delivery split & Overdue Uncollected Orders
        $deliverySplitCount = $paidOrders->where('fulfilment_type', 'delivery')->count();
        $collectionSplitCount = $paidOrders->where('fulfilment_type', 'collection')->count();

        $awaitingPickupOrders = $paidOrders->where('fulfilment_type', 'collection')
            ->where('fulfilment_status', Order::FULFILMENT_READY_FOR_COLLECTION);

        $configuredOverdueDays = LaunchSetting::get('fulfilment.collection_overdue_days');
        $overdueThresholdDays = ($configuredOverdueDays !== null && is_numeric($configuredOverdueDays) && (int) $configuredOverdueDays > 0)
            ? (int) $configuredOverdueDays
            : null;

        $overduePickupCount = null;
        if ($overdueThresholdDays !== null) {
            $cutoff = now($timezone)->subDays($overdueThresholdDays);
            $overduePickupCount = $awaitingPickupOrders->filter(function (Order $o) use ($readyHistoryMap, $cutoff) {
                $readyAt = $o->ready_for_collection_at ?? $readyHistoryMap->get($o->id) ?? $o->paid_at ?? $o->created_at;
                return Carbon::parse($readyAt)->lte($cutoff);
            })->count();
        }

        return [
            'has_data' => $hasData,
            'message' => $hasData ? null : 'No data for this period',
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $reportTimezone,
            ],
            'summary' => [
                'paid_orders_count' => $paidOrders->count(),
                'orders_fulfilled_count' => $fulfilledCount,
                'delayed_orders_count' => $delayedOrdersCount,
                'delivery_problems_count' => $problemsInPeriod->count(),
                'eta_tracked_delivered_count' => $etaTrackedCount,
                'on_time_delivered_count' => $onTimeCount,
                'late_delivered_count' => $lateCount,
                'on_time_rate_percent' => $onTimeRatePercent,
                'on_time_notice' => $etaTrackedCount === 0
                    ? 'No promised delivery ETA was recorded for delivered orders in this period — on-time rate is not calculated.'
                    : "Calculated strictly from {$etaTrackedCount} delivered order(s) with a recorded promised ETA.",
            ],
            'stage_breakdown' => $stageBreakdown,
            'turnaround' => [
                'paid_to_dispatched' => $paidToDispatchedHours,
                'dispatched_to_delivered' => $dispatchedToDeliveredHours,
                'paid_to_ready_for_collection' => $paidToReadyForCollectionHours,
            ],
            'delay_reasons' => $reasonCounts,
            'problem_outcomes' => $problemOutcomes,
            'split' => [
                'delivery_orders_count' => $deliverySplitCount,
                'collection_orders_count' => $collectionSplitCount,
                'awaiting_pickup_count' => $awaitingPickupOrders->count(),
                'overdue_threshold_days' => $overdueThresholdDays,
                'overdue_pickup_count' => $overduePickupCount,
                'overdue_notice' => $overdueThresholdDays === null
                    ? 'Overdue collection threshold [TO BE CONFIRMED BY ASATECHUB] — uncollected overdue count is withheld until configured.'
                    : "Orders awaiting pickup longer than {$overdueThresholdDays} day(s).",
            ],
            'recent_problems' => $problemsInPeriod->take(15)->map(fn (DeliveryProblem $p) => [
                'reference' => $p->reference,
                'order_reference' => $p->order?->reference ?? 'N/A',
                'problem_type' => $p->problem_type_label,
                'status' => $p->status,
                'triage_decision' => $p->triage_decision,
                'reported_at' => $p->created_at?->format('d M Y, H:i'),
            ])->values()->all(),
        ];
    }

    protected function computeAverageHours($orders, callable $fromAccessor, callable $toAccessor): array
    {
        $sampleCount = 0;
        $totalSeconds = 0;

        foreach ($orders as $order) {
            $from = $fromAccessor($order);
            $to = $toAccessor($order);
            if ($from instanceof Carbon && $to instanceof Carbon && $to->gte($from)) {
                $totalSeconds += $from->diffInSeconds($to);
                $sampleCount++;
            }
        }

        return [
            'sample_count' => $sampleCount,
            'average_hours' => $sampleCount > 0 ? round(($totalSeconds / $sampleCount) / 3600, 1) : null,
        ];
    }
}
