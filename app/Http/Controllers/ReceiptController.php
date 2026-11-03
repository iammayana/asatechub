<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\GuestTokenManager;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptController extends Controller
{
    /**
     * Display Paid-Only Printable Receipt.
     * Enforces AGENTS.md §5:
     * - Receipts strictly issued after Paid status (HTTP 403 if unpaid).
     * - Strict order reference compliance: uses official ASH- reference, no invented RC- namespace.
     * - Server-side authorization: authenticated customer owner, authorized staff, or verified guest.
     */
    public function show(Request $request, string $reference): Response
    {
        $order = Order::where('reference', $reference)
            ->with(['items'])
            ->firstOrFail();

        // 1. Strict Payment Status Boundary: Paid orders ONLY
        if ($order->payment_status !== Order::PAYMENT_PAID) {
            abort(403, 'Receipts are strictly issued after payment has been verified by ASATECHUB staff.');
        }

        // 2. Strict Ownership Authorization Boundary
        $this->authorizeAccess($request, $order);

        return Inertia::render('Storefront/Receipt', [
            'receipt' => [
                'reference' => $order->reference,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'fulfilment_type' => $order->fulfilment_type,
                'delivery_address' => $order->delivery_address,
                'paid_at' => $order->paid_at ? $order->paid_at->format('d F Y • H:i WAT') : now()->format('d F Y • H:i WAT'),
                'subtotal_naira' => number_format($order->subtotal_kobo / 100, 2),
                'delivery_fee_naira' => number_format($order->delivery_fee_kobo / 100, 2),
                'total_amount_naira' => number_format($order->total_amount_kobo / 100, 2),
                'items' => $order->items->map(fn($item) => [
                    'name' => $item->product_name,
                    'spec_summary' => $item->product_spec_summary,
                    'quantity' => $item->quantity,
                    'unit_price_naira' => number_format($item->unit_price_kobo / 100, 2),
                    'line_total_naira' => number_format($item->line_total_kobo / 100, 2),
                ]),
            ],
        ]);
    }

    /**
     * Authorize access to receipt.
     * Ensures authenticated users cannot access other customers' receipts,
     * and guests cannot access without a valid cryptographic guest token matching the order.
     */
    private function authorizeAccess(Request $request, Order $order): void
    {
        if (auth()->check()) {
            $user = auth()->user();

            // Authorized staff for customer product sales orders & receipts: Owner and Sales only.
            // Technicians see assigned service jobs only (AGENTS.md §4).
            if ($user?->isOwner() || $user?->isSales()) {
                return;
            }

            if ($user?->isTechnician()) {
                abort(403, 'Technicians are not authorized to view customer sales receipts.');
            }

            // Order belongs to an authenticated user: strictly enforce owner match
            if ($order->user_id !== null) {
                if ($order->user_id === $user?->id) {
                    return;
                }
                // Cross-customer access forbidden
                abort(403, 'Unauthorized receipt access. You do not own this order.');
            }
        }

        // Cryptographic HMAC signed URL from official transactional email (secure guest receipt link)
        if ($request->hasValidSignature()) {
            return;
        }

        // Guest token verification (cookie, session, or query token)
        $token = $request->cookie("ash_guest_{$order->reference}")
            ?? session("guest_tokens.{$order->reference}")
            ?? $request->query('token');

        if (!empty($token) && !empty($order->guest_token_hash)) {
            if (GuestTokenManager::verifyToken($token, $order->guest_token_hash)) {
                return;
            }
        }

        abort(403, 'Unauthorized receipt access. Valid guest order credentials are required.');
    }
}
