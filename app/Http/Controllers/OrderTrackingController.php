<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SubmitEvidenceRequest;
use App\Models\AuditLog;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Operations\OrderCancellationOperation;
use App\Services\PaymentEvidenceService;
use App\Support\GuestTokenManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderTrackingController extends Controller
{
    /**
     * Display the Track Order Lookup Form.
     */
    public function lookup(): Response
    {
        return Inertia::render('Storefront/TrackLookup');
    }

    /**
     * Display detailed Order Status, Bank Instructions, and Evidence Submission Interface.
     */
    public function show(Request $request, string $reference): Response
    {
        $order = Order::where('reference', $reference)
            ->with([
                'items',
                'statusHistory' => fn($q) => $q->orderBy('created_at', 'asc'),
                'activeCollectionCode',
            ])
            ->firstOrFail();

        // Access Verification: Authenticated Account OR Cryptographic Guest Token
        $this->authorizeOrderAccess($request, $order);

        $bankDetails = null;

        if (in_array($order->payment_status, [Order::PAYMENT_AWAITING_PAYMENT, Order::PAYMENT_VERIFICATION_PENDING], true)) {
            if (!empty($order->receiving_bank_name) && !empty($order->receiving_account_number)) {
                // Option B: Snapshotted receiving bank details (immutable per-order)
                $bankDetails = [
                    'bank_name' => $order->receiving_bank_name,
                    'account_name' => $order->receiving_account_name,
                    'account_number' => $order->receiving_account_number,
                    'reference' => $order->reference,
                    'amount_naira' => number_format($order->total_amount_kobo / 100, 2),
                    'is_legacy' => false,
                ];
            } else {
                // Legacy order created before receiving-bank snapshotting
                $bankDetails = [
                    'bank_name' => LaunchSetting::get('bank_name') ?? LaunchSetting::get('bank.name'),
                    'account_name' => LaunchSetting::get('account_name') ?? LaunchSetting::get('bank.account_name'),
                    'account_number' => LaunchSetting::get('account_number') ?? LaunchSetting::get('bank.account_number'),
                    'reference' => $order->reference,
                    'amount_naira' => number_format($order->total_amount_kobo / 100, 2),
                    'is_legacy' => true,
                    'support_email' => LaunchSetting::get('business.email'),
                    'support_phone' => LaunchSetting::get('business.phone'),
                ];
            }
        }

        $canSubmitEvidence = in_array($order->payment_status, [Order::PAYMENT_AWAITING_PAYMENT], true)
            || ($order->payment_status === Order::PAYMENT_VERIFICATION_PENDING && $order->evidence_review_status === Order::EVIDENCE_REJECTED);

        $canCancel = $order->payment_status === Order::PAYMENT_AWAITING_PAYMENT && $order->fulfilment_status !== Order::FULFILMENT_CANCELLED;
        $canRequestCancel = $order->payment_status === Order::PAYMENT_VERIFICATION_PENDING && !$order->cancellation_requested;

        // Secure Collection Code disclosure: ONLY when verified Paid and Ready for Collection
        $decryptedCollectionCode = null;
        if ($order->isPaid() && $order->fulfilment_type === 'collection' && $order->isReadyForCollection() && $order->activeCollectionCode) {
            $decryptedCollectionCode = app(\App\Services\OrderCollectionCodeService::class)
                ->decryptForCustomer($order->activeCollectionCode);
        }

        return Inertia::render('Storefront/OrderDetail', [
            'order' => [
                'reference' => $order->reference,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'fulfilment_type' => $order->fulfilment_type,
                'delivery_address' => $order->delivery_address,
                'subtotal_naira' => number_format($order->subtotal_kobo / 100, 2),
                'delivery_fee_naira' => number_format($order->delivery_fee_kobo / 100, 2),
                'total_amount_naira' => number_format($order->total_amount_kobo / 100, 2),
                'payment_status' => $order->payment_status,
                'evidence_review_status' => $order->evidence_review_status,
                'fulfilment_status' => $order->fulfilment_status,
                'stock_reservation_status' => $order->stock_reservation_status,
                'cancellation_requested' => (bool) $order->cancellation_requested,
                'cancellation_request_reason' => $order->cancellation_request_reason,
                'cancellation_reason' => $order->cancellation_reason,
                'created_at' => $order->created_at->format('d M Y, H:i WAT'),
                'expires_at' => $order->expires_at?->format('d M Y, H:i WAT'),
                'paid_at' => $order->paid_at?->format('d M Y, H:i WAT'),
                'dispatched_at' => $order->dispatched_at?->format('d M Y, H:i WAT'),
                'delivered_at' => $order->delivered_at?->format('d M Y, H:i WAT'),
                'collected_at' => $order->collected_at?->format('d M Y, H:i WAT'),
                'cancelled_at' => $order->cancelled_at?->format('d M Y, H:i WAT'),
                'is_overdue' => now()->gte($order->expires_at),
                'courier_name' => $order->courier_name,
                'courier_tracking_reference' => $order->courier_tracking_reference,
                'collection_code' => $decryptedCollectionCode,
                'collection_code_expires_at' => $order->activeCollectionCode?->expires_at?->format('d M Y, H:i WAT'),
                'pickup_location' => 'ASATECHUB Kaduna Centre, Kaduna State, Nigeria',
                'items' => $order->items->map(fn($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'product_spec_summary' => $item->product_spec_summary,
                    'unit_price_naira' => number_format($item->unit_price_kobo / 100, 2),
                    'quantity' => $item->quantity,
                    'line_total_naira' => number_format($item->line_total_kobo / 100, 2),
                ]),
                'history' => $order->statusHistory->map(fn($h) => [
                    'id' => $h->id,
                    'status_type' => $h->status_type,
                    'to_status' => $h->to_status,
                    'customer_message' => $h->customer_message,
                    'created_at' => $h->created_at->format('d M Y, H:i WAT'),
                ]),
            ],
            'bankDetails' => $bankDetails,
            'canSubmitEvidence' => $canSubmitEvidence,
            'canCancel' => $canCancel,
            'canRequestCancel' => $canRequestCancel,
            'receiptAvailable' => $order->payment_status === Order::PAYMENT_PAID,
            'isAuthorizedGuest' => true,
        ]);
    }

    /**
     * Submit or Resubmit payment evidence for an order.
     */
    public function submitEvidence(
        SubmitEvidenceRequest $request,
        string $reference,
        PaymentEvidenceService $evidenceService
    ): RedirectResponse {
        $order = Order::where('reference', $reference)->firstOrFail();
        $this->authorizeOrderAccess($request, $order);

        $data = $request->validated();
        $data['raw_guest_token'] = $data['raw_guest_token'] ?? $this->resolveGuestToken($request, $order);

        $file = $request->file('receipt_file');

        $evidenceService->submitEvidence($order->id, $data, $file);

        return redirect()->route('orders.show', ['reference' => $order->reference])
            ->with('success', 'Payment evidence submitted! Staff will verify funds before marking your order Paid.');
    }

    /**
     * Customer order cancellation or staff cancellation request.
     * Uses atomic OrderCancellationOperation.
     */
    public function cancel(Request $request, string $reference): RedirectResponse
    {
        $order = Order::where('reference', $reference)->firstOrFail();
        $this->authorizeOrderAccess($request, $order);

        $actorRole = auth()->check()
            ? (auth()->user()?->isStaff() ? (auth()->user()->role?->name ?? 'staff') : 'customer')
            : 'guest';
        $actorId = auth()->id();

        $result = OrderCancellationOperation::execute(
            $order->id,
            actorRole: $actorRole,
            actorId: $actorId,
            reasonNote: $request->input('reason', 'Customer requested order cancellation.')
        );

        return redirect()->route('orders.show', ['reference' => $order->reference])
            ->with('success', $result['message']);
    }

    /**
     * Authorizes access to the order by user identity or cryptographic guest token.
     */
    private function authorizeOrderAccess(Request $request, Order $order): void
    {
        if (auth()->check()) {
            $user = auth()->user();

            // Authorized staff for customer product sales orders: Owner and Sales only.
            // Technicians see assigned service jobs only (AGENTS.md §4).
            if ($user?->isOwner() || $user?->isSales()) {
                return;
            }

            if ($user?->isTechnician()) {
                abort(403, 'Technicians are not authorized to view customer sales orders.');
            }

            if ($order->user_id !== null) {
                if ($order->user_id === $user?->id) {
                    return;
                }
                // Cross-customer access strictly forbidden
                abort(403, 'Unauthorized order access. You do not own this order.');
            }
        }

        // Cryptographic HMAC signed URL from official transactional email (secure guest link)
        if ($request->hasValidSignature()) {
            return;
        }

        $token = $this->resolveGuestToken($request, $order);
        if (!empty($token) && !empty($order->guest_token_hash)) {
            if (GuestTokenManager::verifyToken($token, $order->guest_token_hash)) {
                // If query token was provided, preserve it in session for seamless subsequent requests
                if ($request->query('token') === $token) {
                    session()->put("guest_tokens.{$order->reference}", $token);
                }
                return;
            }
        }

        abort(403, 'Unauthorized order access. Valid guest order credentials are required.');
    }

    /**
     * Resolves the guest token from request inputs, session, or cookie.
     */
    private function resolveGuestToken(Request $request, Order $order): ?string
    {
        $token = $request->cookie("ash_guest_{$order->reference}");

        if (empty($token)) {
            $token = session("guest_tokens.{$order->reference}");
        }

        if (empty($token)) {
            $token = $request->query('token') ?? $request->input('raw_guest_token');
        }

        return $token;
    }
}
