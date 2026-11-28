<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DispatchOrderRequest;
use App\Http\Requests\Admin\ExecuteProductHandoverRequest;
use App\Http\Requests\Admin\MarkOrderDeliveredRequest;
use App\Http\Requests\Admin\RecordDeliveryUpdateRequest;
use App\Http\Requests\Admin\RecordFulfilmentDelayRequest;
use App\Http\Requests\Admin\RecordItemPickRequest;
use App\Http\Requests\Admin\TriageDeliveryProblemRequest;
use App\Http\Requests\Admin\VerifyCollectionCodeRequest;
use App\Http\Requests\StoreDeliveryProblemRequest;
use App\Models\DeliveryProblem;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Services\DeliveryProblemService;
use App\Services\OrderFulfilmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderFulfilmentController extends Controller
{
    public function __construct(
        protected OrderFulfilmentService $fulfilmentService
    ) {}

    /**
     * Display the Paid-Only Fulfilment Queue.
     */
    public function index(Request $request): Response
    {
        $tab = $request->query('tab', 'all');
        $type = $request->query('type');
        $search = $request->query('search');

        $query = Order::query()
            ->where('payment_status', Order::PAYMENT_PAID)
            ->with(['items.product', 'activeCollectionCode', 'deliveryProblems']);

        if ($type && in_array($type, ['delivery', 'collection'], true)) {
            $query->where('fulfilment_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        // Tab filters
        match ($tab) {
            'processing' => $query->where('fulfilment_status', Order::FULFILMENT_PROCESSING),
            'picking' => $query->where('fulfilment_status', Order::FULFILMENT_PICKING),
            'packed' => $query->where('fulfilment_status', Order::FULFILMENT_PACKED),
            'ready' => $query->whereIn('fulfilment_status', [
                Order::FULFILMENT_READY,
                Order::FULFILMENT_READY_FOR_COLLECTION,
            ]),
            'shipped' => $query->where('fulfilment_status', Order::FULFILMENT_SHIPPED),
            'delayed' => $query->where('is_delayed', true),
            'problems' => $query->whereHas('deliveryProblems', fn ($q) => $q->whereIn('status', DeliveryProblem::OPEN_STATUSES)),
            'completed' => $query->whereIn('fulfilment_status', [
                Order::FULFILMENT_DELIVERED,
                Order::FULFILMENT_COLLECTED,
            ]),
            default => null,
        };

        // Oldest verified payment first
        $orders = $query->orderBy('paid_at', 'asc')
            ->orderBy('created_at', 'asc')
            ->paginate(15)
            ->withQueryString();

        // Calculate queue counts for tabs
        $baseCountQuery = Order::query()->where('payment_status', Order::PAYMENT_PAID);
        if ($type && in_array($type, ['delivery', 'collection'], true)) {
            $baseCountQuery->where('fulfilment_type', $type);
        }

        $counts = [
            'all' => (clone $baseCountQuery)->count(),
            'processing' => (clone $baseCountQuery)->where('fulfilment_status', Order::FULFILMENT_PROCESSING)->count(),
            'picking' => (clone $baseCountQuery)->where('fulfilment_status', Order::FULFILMENT_PICKING)->count(),
            'packed' => (clone $baseCountQuery)->where('fulfilment_status', Order::FULFILMENT_PACKED)->count(),
            'ready' => (clone $baseCountQuery)->whereIn('fulfilment_status', [
                Order::FULFILMENT_READY,
                Order::FULFILMENT_READY_FOR_COLLECTION,
            ])->count(),
            'shipped' => (clone $baseCountQuery)->where('fulfilment_status', Order::FULFILMENT_SHIPPED)->count(),
            'delayed' => (clone $baseCountQuery)->where('is_delayed', true)->count(),
            'problems' => (clone $baseCountQuery)->whereHas('deliveryProblems', fn ($q) => $q->whereIn('status', DeliveryProblem::OPEN_STATUSES))->count(),
            'completed' => (clone $baseCountQuery)->whereIn('fulfilment_status', [
                Order::FULFILMENT_DELIVERED,
                Order::FULFILMENT_COLLECTED,
            ])->count(),
        ];

        return Inertia::render('Admin/Fulfilment/Index', [
            'orders' => $orders->through(fn (Order $order) => [
                'id' => $order->id,
                'reference' => $order->reference,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'fulfilment_type' => $order->fulfilment_type,
                'fulfilment_status' => $order->fulfilment_status,
                'stock_reservation_status' => $order->stock_reservation_status,
                'fulfilment_cycle' => $order->fulfilment_cycle,
                'is_delayed' => (bool) $order->is_delayed,
                'delay_reason' => $order->delay_reason,
                'delay_new_eta' => $order->delay_new_eta?->format('d M Y'),
                'open_problems_count' => $order->deliveryProblems->filter(fn ($p) => $p->isOpen())->count(),
                'total_amount_naira' => number_format($order->total_amount_kobo / 100, 2),
                'items_count' => $order->items->count(),
                'total_units' => $order->items->sum('quantity'),
                'picked_units' => $order->items->sum('picked_quantity'),
                'paid_at' => $order->paid_at?->format('d M Y, H:i'),
                'created_at' => $order->created_at->format('d M Y, H:i'),
                'is_fully_picked' => $order->items->every(fn ($i) => $i->isFullyPicked()),
                'has_active_code' => $order->activeCollectionCode !== null,
            ]),
            'filters' => [
                'tab' => $tab,
                'type' => $type,
                'search' => $search,
            ],
            'counts' => $counts,
        ]);
    }

    /**
     * Display detailed Fulfilment Workspace for a specific order.
     */
    public function show(string $reference): Response
    {
        $order = Order::where('reference', $reference)
            ->where('payment_status', Order::PAYMENT_PAID)
            ->with([
                'items.product',
                'statusHistory' => fn ($q) => $q->orderBy('created_at', 'asc'),
                'activeCollectionCode',
                'handover.staffUser',
                'deliveryProblems.affectedOrderItem',
                'deliveryProblems.triagedByUser',
                'deliveryProblems.resolvedByUser',
            ])
            ->firstOrFail();

        $activeCode = $order->activeCollectionCode;

        return Inertia::render('Admin/Fulfilment/Show', [
            'order' => [
                'id' => $order->id,
                'reference' => $order->reference,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'fulfilment_type' => $order->fulfilment_type,
                'delivery_address' => $order->delivery_address,
                'delivery_city' => $order->delivery_city,
                'delivery_state' => $order->delivery_state,
                'fulfilment_status' => $order->fulfilment_status,
                'stock_reservation_status' => $order->stock_reservation_status,
                'fulfilment_cycle' => $order->fulfilment_cycle,
                'redelivery_count' => $order->redelivery_count,
                'is_delayed' => (bool) $order->is_delayed,
                'delay_reason' => $order->delay_reason,
                'delay_reason_label' => $order->delay_reason
                    ? (OrderFulfilmentService::DELAY_REASONS[$order->delay_reason] ?? $order->delay_reason)
                    : null,
                'delay_new_eta' => $order->delay_new_eta?->format('d M Y, H:i'),
                'delay_new_eta_date' => $order->delay_new_eta?->format('Y-m-d'),
                'promised_eta' => $order->promised_eta?->format('d M Y, H:i'),
                'promised_eta_date' => $order->promised_eta?->format('Y-m-d'),
                'delay_customer_message' => $order->delay_customer_message,
                'delayed_at' => $order->delayed_at?->format('d M Y, H:i'),
                'delay_resolved_at' => $order->delay_resolved_at?->format('d M Y, H:i'),
                'courier_name' => $order->courier_name,
                'courier_tracking_reference' => $order->courier_tracking_reference,
                'dispatched_at' => $order->dispatched_at?->format('d M Y, H:i'),
                'ready_for_collection_at' => $order->ready_for_collection_at?->format('d M Y, H:i'),
                'failed_attempts_count' => $order->failed_attempts_count,
                'delivered_at' => $order->delivered_at?->format('d M Y, H:i'),
                'received_by_name' => $order->received_by_name,
                'customer_confirmed_receipt_at' => $order->customer_confirmed_receipt_at?->format('d M Y, H:i'),
                'collected_at' => $order->collected_at?->format('d M Y, H:i'),
                'paid_at' => $order->paid_at?->format('d M Y, H:i'),
                'created_at' => $order->created_at->format('d M Y, H:i'),
                'total_amount_naira' => number_format($order->total_amount_kobo / 100, 2),
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'product_spec_summary' => $item->product_spec_summary,
                    'quantity' => $item->quantity,
                    'picked_quantity' => $item->picked_quantity,
                    'is_fully_picked' => $item->isFullyPicked(),
                    'sku' => $item->product?->sku ?? 'N/A',
                ]),
                'history' => $order->statusHistory->map(fn ($h) => [
                    'id' => $h->id,
                    'status_type' => $h->status_type,
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'delay_reason' => $h->delay_reason,
                    'new_eta' => $h->new_eta?->format('d M Y, H:i'),
                    'customer_message' => $h->customer_message,
                    'internal_note' => $h->internal_note,
                    'actor_role' => $h->actor_role,
                    'created_at' => $h->created_at->format('d M Y, H:i'),
                ]),
                'can_start_picking' => $order->canStartPicking(),
                'can_pack' => $order->canPack(),
                'can_mark_ready' => $order->canMarkReady(),
                'can_dispatch' => $order->canDispatch(),
                'can_handover' => $order->canHandover(),
                'can_mark_delayed' => $order->canMarkDelayed(),
                'can_mark_delivered' => $order->canMarkDelivered(),
                'can_record_failed_attempt' => $order->canRecordFailedAttempt(),
                'has_open_delivery_problem' => $order->hasOpenDeliveryProblem(),
                'can_report_counter_problem' => $order->canReportDeliveryProblem(true),
            ],
            'deliveryProblems' => $order->deliveryProblems->map(fn (DeliveryProblem $problem) => [
                'id' => $problem->id,
                'reference' => $problem->reference,
                'problem_type' => $problem->problem_type,
                'problem_type_label' => $problem->problem_type_label,
                'affected_order_item_id' => $problem->affected_order_item_id,
                'affected_product_name' => $problem->affectedOrderItem?->product_name,
                'submitted_by_actor_type' => $problem->submitted_by_actor_type,
                'description' => $problem->description,
                'status' => $problem->status,
                'is_open' => $problem->isOpen(),
                'triage_decision' => $problem->triage_decision,
                'triage_notes' => $problem->triage_notes,
                'customer_resolution_note' => $problem->customer_resolution_note,
                'triaged_by_name' => $problem->triagedByUser?->name,
                'triaged_at' => $problem->triaged_at?->format('d M Y, H:i'),
                'resolved_by_name' => $problem->resolvedByUser?->name,
                'resolved_at' => $problem->resolved_at?->format('d M Y, H:i'),
                'created_at' => $problem->created_at?->format('d M Y, H:i'),
                'evidence_files' => collect($problem->evidence_paths ?? [])->values()->map(fn ($file, $idx) => [
                    'index' => $idx,
                    'name' => $file['original_name'] ?? "evidence-{$idx}",
                    'mime' => $file['mime'] ?? 'application/octet-stream',
                    'download_url' => "/admin/fulfilment/problems/{$problem->reference}/evidence/{$idx}",
                ])->all(),
            ]),
            'collectionCodeStatus' => $activeCode ? [
                'id' => $activeCode->id,
                'status' => $activeCode->status,
                'failed_attempts' => $activeCode->failed_attempts,
                'is_locked' => $activeCode->isLocked(),
                'locked_until' => $activeCode->locked_until?->format('d M Y, H:i'),
                'is_expired' => $activeCode->isExpired(),
                'expires_at' => $activeCode->expires_at->format('d M Y, H:i'),
            ] : null,
            'handover' => $order->handover ? [
                'id' => $order->handover->id,
                'collector_name' => $order->handover->collector_name,
                'collector_phone' => $order->handover->collector_phone,
                'collector_relationship' => $order->handover->collector_relationship,
                'id_type_presented' => $order->handover->id_type_presented,
                'id_reference_masked' => $order->handover->id_reference_masked,
                'is_owner_override' => $order->handover->is_owner_override,
                'owner_override_reason' => $order->handover->owner_override_reason,
                'handed_over_at' => $order->handover->handed_over_at->format('d M Y, H:i'),
                'staff_name' => $order->handover->staffUser?->name,
                'notes' => $order->handover->notes,
            ] : null,
        ]);
    }

    public function startPicking(Request $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->startPicking($order, $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', 'Picking started for order ' . $order->reference);
    }

    public function recordPick(RecordItemPickRequest $request, Order $order): JsonResponse
    {
        $item = $this->fulfilmentService->recordItemPick(
            $order,
            (int) $request->item_id,
            (int) $request->picked_quantity,
            $request->user()
        );

        return response()->json([
            'success' => true,
            'item_id' => $item->id,
            'picked_quantity' => $item->picked_quantity,
            'is_fully_picked' => $item->isFullyPicked(),
            'order_can_pack' => $order->fresh()->canPack(),
        ]);
    }

    public function pack(Request $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->packOrder($order, $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', 'Order ' . $order->reference . ' marked as packed.');
    }

    public function markReady(Request $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->markReady($order, $request->user());

        $msg = $order->fulfilment_type === 'collection'
            ? 'Order marked ready for customer collection. Pickup code generated.'
            : 'Order marked ready for courier dispatch.';

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', $msg);
    }

    public function dispatch(DispatchOrderRequest $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->dispatchDeliveryOrder($order, $request->validated(), $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', 'Order dispatched and physical stock deducted.');
    }

    public function checkCode(VerifyCollectionCodeRequest $request, Order $order): JsonResponse
    {
        $result = $this->fulfilmentService->checkCollectionCode($order, $request->collection_code);

        return response()->json($result);
    }

    public function handover(ExecuteProductHandoverRequest $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->executeHandover($order, $request->validated(), $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', 'Product collection completed and stock deducted successfully.');
    }

    public function reissueCode(Request $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->reissueCollectionCode($order, $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', 'Fresh collection code generated successfully.');
    }

    public function pickSlip(Order $order): Response
    {
        $order->load(['items.product']);

        return Inertia::render('Admin/Fulfilment/PickSlip', [
            'order' => [
                'reference' => $order->reference,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'fulfilment_type' => $order->fulfilment_type,
                'fulfilment_status' => $order->fulfilment_status,
                'paid_at' => $order->paid_at?->format('d M Y, H:i'),
                'items' => $order->items->map(fn ($i) => [
                    'id' => $i->id,
                    'sku' => $i->product?->sku ?? 'N/A',
                    'product_name' => $i->product_name,
                    'product_spec_summary' => $i->product_spec_summary,
                    'quantity' => $i->quantity,
                    'picked_quantity' => $i->picked_quantity,
                ]),
            ],
        ]);
    }

    public function deliveryNote(Order $order): Response
    {
        $order->load(['items', 'handover.staffUser']);

        return Inertia::render('Admin/Fulfilment/DeliveryNote', [
            'order' => [
                'reference' => $order->reference,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'delivery_address' => $order->delivery_address,
                'fulfilment_type' => $order->fulfilment_type,
                'fulfilment_status' => $order->fulfilment_status,
                'courier_name' => $order->courier_name,
                'courier_tracking_reference' => $order->courier_tracking_reference,
                'dispatched_at' => $order->dispatched_at?->format('d M Y, H:i'),
                'collected_at' => $order->collected_at?->format('d M Y, H:i'),
                'items' => $order->items->map(fn ($i) => [
                    'id' => $i->id,
                    'product_name' => $i->product_name,
                    'product_spec_summary' => $i->product_spec_summary,
                    'quantity' => $i->quantity,
                ]),
            ],
            'handover' => $order->handover ? [
                'collector_name' => $order->handover->collector_name,
                'collector_phone' => $order->handover->collector_phone,
                'collector_relationship' => $order->handover->collector_relationship,
                'id_type_presented' => $order->handover->id_type_presented,
                'id_reference_masked' => $order->handover->id_reference_masked,
                'handed_over_at' => $order->handover->handed_over_at->format('d M Y, H:i'),
                'staff_name' => $order->handover->staffUser?->name,
                'is_owner_override' => $order->handover->is_owner_override,
            ] : null,
        ]);
    }

    /**
     * Record a parallel Delayed status update with mandatory reason and revised ETA.
     */
    public function markDelayed(RecordFulfilmentDelayRequest $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->markDelayed($order, $request->validated(), $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', "Delay notice recorded for {$order->reference} and customer notification queued.");
    }

    /**
     * Record an append-only transit update, failed delivery attempt, or controlled delay resumption.
     */
    public function recordDeliveryUpdate(RecordDeliveryUpdateRequest $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->recordDeliveryUpdate($order, $request->validated(), $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', "Delivery update appended to order {$order->reference}.");
    }

    /**
     * Mark a shipped delivery order as Delivered with required timestamp.
     */
    public function markDelivered(MarkOrderDeliveredRequest $request, Order $order): RedirectResponse
    {
        $this->fulfilmentService->markDelivered($order, $request->validated(), $request->user());

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', "Order {$order->reference} marked as Delivered.");
    }

    /**
     * Dedicated Delayed Orders & Delivery Problem Triage workbench.
     */
    public function problemsIndex(Request $request): Response
    {
        $statusFilter = $request->query('status', 'open');
        $search = $request->query('search');

        $problemsQuery = DeliveryProblem::query()
            ->with(['order', 'affectedOrderItem', 'triagedByUser', 'resolvedByUser']);

        if ($search) {
            $problemsQuery->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhereHas('order', function ($oq) use ($search) {
                        $oq->where('reference', 'like', "%{$search}%")
                            ->orWhere('customer_name', 'like', "%{$search}%");
                    });
            });
        }

        match ($statusFilter) {
            'open' => $problemsQuery->whereIn('status', DeliveryProblem::OPEN_STATUSES),
            'reported' => $problemsQuery->where('status', DeliveryProblem::STATUS_REPORTED),
            'investigating' => $problemsQuery->where('status', DeliveryProblem::STATUS_INVESTIGATING),
            'redeliver' => $problemsQuery->where('triage_decision', DeliveryProblem::DECISION_REDELIVER),
            'replace' => $problemsQuery->where('triage_decision', DeliveryProblem::DECISION_REPLACE),
            'refund' => $problemsQuery->where('triage_decision', DeliveryProblem::DECISION_REFUND),
            'resolved' => $problemsQuery->whereIn('status', [DeliveryProblem::STATUS_RESOLVED, DeliveryProblem::STATUS_CLOSED]),
            default => null,
        };

        $problems = $problemsQuery->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        $delayedOrders = Order::query()
            ->where('payment_status', Order::PAYMENT_PAID)
            ->where('is_delayed', true)
            ->orderBy('delayed_at', 'desc')
            ->limit(25)
            ->get()
            ->map(fn (Order $o) => [
                'reference' => $o->reference,
                'customer_name' => $o->customer_name,
                'fulfilment_type' => $o->fulfilment_type,
                'fulfilment_status' => $o->fulfilment_status,
                'delay_reason' => $o->delay_reason,
                'delay_reason_label' => OrderFulfilmentService::DELAY_REASONS[$o->delay_reason] ?? $o->delay_reason,
                'delay_new_eta' => $o->delay_new_eta?->format('d M Y'),
                'delayed_at' => $o->delayed_at?->format('d M Y, H:i'),
                'delay_customer_message' => $o->delay_customer_message,
            ]);

        $counts = [
            'open' => DeliveryProblem::whereIn('status', DeliveryProblem::OPEN_STATUSES)->count(),
            'reported' => DeliveryProblem::where('status', DeliveryProblem::STATUS_REPORTED)->count(),
            'investigating' => DeliveryProblem::where('status', DeliveryProblem::STATUS_INVESTIGATING)->count(),
            'redeliver' => DeliveryProblem::where('triage_decision', DeliveryProblem::DECISION_REDELIVER)->count(),
            'replace' => DeliveryProblem::where('triage_decision', DeliveryProblem::DECISION_REPLACE)->count(),
            'refund' => DeliveryProblem::where('triage_decision', DeliveryProblem::DECISION_REFUND)->count(),
            'resolved' => DeliveryProblem::whereIn('status', [DeliveryProblem::STATUS_RESOLVED, DeliveryProblem::STATUS_CLOSED])->count(),
            'all' => DeliveryProblem::count(),
            'delayed_active' => Order::where('payment_status', Order::PAYMENT_PAID)->where('is_delayed', true)->count(),
        ];

        return Inertia::render('Admin/Fulfilment/Problems', [
            'problems' => $problems->through(fn (DeliveryProblem $problem) => [
                'id' => $problem->id,
                'reference' => $problem->reference,
                'order_reference' => $problem->order?->reference,
                'customer_name' => $problem->order?->customer_name,
                'fulfilment_type' => $problem->order?->fulfilment_type,
                'fulfilment_status' => $problem->order?->fulfilment_status,
                'problem_type' => $problem->problem_type,
                'problem_type_label' => $problem->problem_type_label,
                'affected_product_name' => $problem->affectedOrderItem?->product_name,
                'description' => $problem->description,
                'status' => $problem->status,
                'is_open' => $problem->isOpen(),
                'triage_decision' => $problem->triage_decision,
                'triage_notes' => $problem->triage_notes,
                'customer_resolution_note' => $problem->customer_resolution_note,
                'triaged_by_name' => $problem->triagedByUser?->name,
                'triaged_at' => $problem->triaged_at?->format('d M Y, H:i'),
                'resolved_by_name' => $problem->resolvedByUser?->name,
                'resolved_at' => $problem->resolved_at?->format('d M Y, H:i'),
                'created_at' => $problem->created_at?->format('d M Y, H:i'),
                'evidence_count' => count($problem->evidence_paths ?? []),
            ]),
            'delayedOrders' => $delayedOrders,
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
            ],
            'counts' => $counts,
        ]);
    }

    /**
     * Log a problem reported at the collection counter or by staff, blocking handover until resolved.
     */
    public function reportCounterProblem(
        StoreDeliveryProblemRequest $request,
        Order $order,
        DeliveryProblemService $problemService
    ): RedirectResponse {
        $problem = $problemService->reportProblem(
            $order,
            $request->validated(),
            $request->file('evidence_files', []),
            $request->user(),
            'staff'
        );

        return redirect()->route('admin.fulfilment.show', $order->reference)
            ->with('success', "Problem {$problem->reference} logged and routed to triage. Handover is held until resolved.");
    }

    /**
     * Save staff triage decision (Investigate / Redeliver / Replace / Refund).
     */
    public function triageProblem(
        TriageDeliveryProblemRequest $request,
        DeliveryProblem $problem,
        DeliveryProblemService $problemService
    ): RedirectResponse {
        $updated = $problemService->triageProblem($problem, $request->validated(), $request->user());

        return redirect()->back()
            ->with('success', "Problem {$updated->reference} triaged as " . strtoupper((string) $updated->triage_decision) . '.');
    }

    /**
     * Mark a delivery problem as Resolved after follow-up actions complete.
     */
    public function resolveProblem(
        Request $request,
        DeliveryProblem $problem,
        DeliveryProblemService $problemService
    ): RedirectResponse {
        $validated = $request->validate([
            'customer_resolution_note' => ['required', 'string', 'min:10', 'max:1500'],
            'triage_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $resolved = $problemService->resolveProblem($problem, $validated, $request->user());

        return redirect()->back()
            ->with('success', "Problem {$resolved->reference} marked as Resolved.");
    }

    /**
     * Stream private problem evidence file to authorized Owner/Sales staff only.
     */
    public function downloadProblemEvidence(DeliveryProblem $problem, int $index): StreamedResponse
    {
        $files = $problem->evidence_paths ?? [];
        if (!isset($files[$index])) {
            abort(404, 'Evidence attachment not found.');
        }

        $file = $files[$index];
        $path = $file['path'] ?? null;
        if (!$path || !Storage::disk('private')->exists($path)) {
            abort(404, 'Evidence file missing from private storage.');
        }

        return Storage::disk('private')->response($path, $file['original_name'] ?? "problem-evidence-{$index}", [
            'Content-Type' => $file['mime'] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
