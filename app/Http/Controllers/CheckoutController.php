<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\LaunchSetting;
use App\Services\CheckoutService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    /**
     * Display the Checkout Screen.
     * Enforces customer-only authentication via route middleware.
     */
    public function create(Request $request): Response
    {
        $bankConfigured = LaunchSetting::areBankDetailsConfigured();

        $rawDeliveryFee = LaunchSetting::get('delivery_fee_kaduna_kobo')
            ?? LaunchSetting::get('delivery_fee_kaduna');

        $deliveryFeeKobo = 0;
        $deliveryAvailable = false;

        if ($rawDeliveryFee !== null && trim((string) $rawDeliveryFee) !== '') {
            $deliveryFeeKobo = is_numeric($rawDeliveryFee) && (int) $rawDeliveryFee > 10000
                ? (int) $rawDeliveryFee
                : Money::fromNaira((string) $rawDeliveryFee)->getKobo();
            $deliveryAvailable = true;
        }

        $user = $request->user();

        $savedAddresses = $user
            ? $user->addresses()
                ->get()
                ->map(fn ($addr) => [
                    'id' => $addr->id,
                    'label' => $addr->label,
                    'full_address' => $addr->full_address,
                    'delivery_phone' => $addr->delivery_phone,
                    'city' => $addr->city ?? '',
                    'state' => $addr->state ?? 'Kaduna State',
                    'is_default' => (bool) $addr->is_default,
                ])
                ->values()
            : collect();

        $defaultAddress = $savedAddresses->firstWhere('is_default', true) ?? $savedAddresses->first();

        return Inertia::render('Storefront/Checkout', [
            'bankConfigured' => $bankConfigured,
            'deliveryAvailable' => $deliveryAvailable,
            'deliveryFeeKobo' => $deliveryFeeKobo,
            'deliveryFeeNaira' => number_format($deliveryFeeKobo / 100, 2),
            'customerDefaults' => [
                'name' => $user?->name ?? '',
                'email' => $user?->email ?? '',
                'phone' => $user?->phone ?? '',
                'delivery_address' => $defaultAddress['full_address'] ?? '',
                'delivery_phone' => $defaultAddress['delivery_phone'] ?? ($user?->phone ?? ''),
                'delivery_city' => $defaultAddress['city'] ?? '',
                'delivery_state' => $defaultAddress['state'] ?? 'Kaduna State',
            ],
            'savedAddresses' => $savedAddresses,
            'defaultAddress' => $defaultAddress,
            'sessionId' => session()->getId(),
        ]);
    }

    /**
     * Process order placement via server-authoritative CheckoutService.
     */
    public function store(CheckoutRequest $request, CheckoutService $checkoutService): RedirectResponse
    {
        $payload = $request->validated();
        $payload['session_id'] = session()->getId();

        $result = $checkoutService->placeOrder($payload);
        $order = $result->order;

        $response = redirect()->route('orders.show', ['reference' => $order->reference]);

        // Secure Guest Cookie & Session Handling
        if ($result->rawGuestToken !== null) {
            session()->put("guest_tokens.{$order->reference}", $result->rawGuestToken);

            // Set secure HttpOnly cookie for persistent guest access
            $cookie = cookie(
                name: "ash_guest_{$order->reference}",
                value: $result->rawGuestToken,
                minutes: 60 * 24 * 30, // 30 days
                path: '/',
                domain: null,
                secure: $request->isSecure(),
                httpOnly: true,
                raw: false,
                sameSite: 'Lax'
            );

            $response->withCookie($cookie);
        }

        return $response->with('success', 'Order created successfully! Please complete bank transfer to proceed.');
    }
}
