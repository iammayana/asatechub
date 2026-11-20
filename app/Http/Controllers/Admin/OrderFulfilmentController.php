<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DispatchOrderRequest;
use App\Http\Requests\Admin\ExecuteProductHandoverRequest;
use App\Http\Requests\Admin\RecordItemPickRequest;
use App\Http\Requests\Admin\VerifyCollectionCodeRequest;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Services\OrderFulfilmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
            ->with(['items.product', 'activeCollectionCode']);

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
                'courier_name' => $order->courier_name,
                'courier_tracking_reference' => $order->courier_tracking_reference,
                'dispatched_at' => $order->dispatched_at?->format('d M Y, H:i'),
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
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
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
            ],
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
}
