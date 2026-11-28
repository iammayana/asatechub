<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendOrderNotificationJob;
use App\Mail\Account\CustomerEmailChangeConfirmMailable;
use App\Mail\Account\CustomerPasswordResetMailable;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\EmailChangeRequest;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\OrderNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase5Stage51AccountAndAddressesTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeCustomer(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Amina Yusuf',
            'email' => 'amina.' . Str::lower(Str::random(6)) . '@example.com',
            'phone' => '08031234567',
            'whatsapp_phone' => null,
            'password' => Hash::make('Password123!'),
            'role_id' => null,
            'is_active' => true,
            'email_verified_at' => now(),
            'optional_order_updates_email' => true,
            'optional_service_updates_email' => true,
        ], $overrides));
    }

    protected function makeStaff(string $roleSlug): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleSlug],
            ['display_name' => ucfirst($roleSlug), 'description' => "{$roleSlug} role"]
        );

        return User::create([
            'name' => ucfirst($roleSlug) . ' Staff',
            'email' => $roleSlug . '.' . Str::lower(Str::random(6)) . '@asatechub.test',
            'phone' => '08090000001',
            'password' => Hash::make('StaffPass123!'),
            'role_id' => $role->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    protected function seedConfiguredBankAndDelivery(): void
    {
        $settings = [
            ['key' => 'bank.name', 'group' => 'bank', 'label' => 'Bank Name', 'value' => 'SAMPLE Bank Kaduna', 'status' => 'configured'],
            ['key' => 'bank.account_name', 'group' => 'bank', 'label' => 'Account Name', 'value' => 'ASATECHUB SAMPLE', 'status' => 'configured'],
            ['key' => 'bank.account_number', 'group' => 'bank', 'label' => 'Account Number', 'value' => '0123456789', 'status' => 'configured'],
            ['key' => 'delivery_fee_kaduna_kobo', 'group' => 'delivery', 'label' => 'Delivery Fee', 'value' => '250000', 'status' => 'configured'],
        ];

        foreach ($settings as $item) {
            LaunchSetting::updateOrCreate(
                ['key' => $item['key']],
                [
                    'group' => $item['group'],
                    'label' => $item['label'],
                    'value' => $item['value'],
                    'is_secret' => false,
                    'is_required_for_launch' => true,
                    'status' => $item['status'],
                ]
            );
        }
    }

    protected function makeSellableProduct(int $onHand = 5): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'laptops'],
            ['name' => 'Laptops', 'description' => 'Laptops', 'display_order' => 1, 'is_active' => true]
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'ASATECHUB Test Laptop ' . Str::random(4),
            'slug' => 'asatechub-test-laptop-' . Str::lower(Str::random(6)),
            'sku' => 'ASH-TST-' . Str::upper(Str::random(6)),
            'brand' => 'Lenovo',
            'model' => 'ThinkPad T14',
            'condition' => 'brand_new',
            'spec_summary' => '16GB RAM, 512GB SSD',
            'specifications' => ['RAM' => '16GB'],
            'base_price_kobo' => 45000000,
            'is_published' => true,
            'is_featured' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'on_hand' => $onHand,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        return $product;
    }

    public function test_customer_can_update_profile_without_changing_email(): void
    {
        Mail::fake();
        $customer = $this->makeCustomer();

        $response = $this->actingAs($customer)->patch('/customer/profile', [
            'name' => 'Amina Ibrahim',
            'email' => $customer->email,
            'phone' => '08051112233',
            'whatsapp_phone' => '+2348051112233',
        ]);

        $response->assertRedirect('/customer/profile');
        $response->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('Amina Ibrahim', $customer->name);
        $this->assertSame('08051112233', $customer->phone);
        $this->assertSame('+2348051112233', $customer->whatsapp_phone);
        $this->assertDatabaseCount('email_change_requests', 0);
        Mail::assertNothingSent();
    }

    public function test_email_change_requires_explicit_post_confirmation_and_enforces_token_security(): void
    {
        Mail::fake();
        $originalEmail = 'amina.original.' . Str::lower(Str::random(5)) . '@example.com';
        $newEmail1 = 'amina.new1.' . Str::lower(Str::random(5)) . '@example.com';
        $newEmail2 = 'amina.new2.' . Str::lower(Str::random(5)) . '@example.com';
        $customer = $this->makeCustomer(['email' => $originalEmail]);
        $otherCustomer = $this->makeCustomer();

        // 1. Initiate first email change
        $response = $this->actingAs($customer)->patch('/customer/profile', [
            'name' => $customer->name,
            'email' => $newEmail1,
            'phone' => $customer->phone,
            'whatsapp_phone' => '',
        ]);

        $response->assertRedirect('/customer/profile');
        $customer->refresh();
        $this->assertSame($originalEmail, $customer->email, 'Email must remain unchanged before confirmation');

        $capturedUrl1 = null;
        Mail::assertSent(CustomerEmailChangeConfirmMailable::class, function (CustomerEmailChangeConfirmMailable $mail) use ($newEmail1, &$capturedUrl1) {
            if ($mail->hasTo($newEmail1)) {
                $capturedUrl1 = $mail->confirmUrl;
                return true;
            }
            return false;
        });
        $this->assertNotNull($capturedUrl1);
        $rawToken1 = basename(parse_url($capturedUrl1, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $rawToken1);

        // Verify token is stored hashed, not plaintext
        $request1 = EmailChangeRequest::where('user_id', $customer->id)->where('new_email', $newEmail1)->firstOrFail();
        $this->assertSame(hash('sha256', $rawToken1), $request1->token_hash);

        // Audit logs must never expose raw token
        $auditPayloads = AuditLog::where('user_id', $customer->id)->pluck('new_values')->map(fn ($v) => json_encode($v))->implode(' ');
        $this->assertStringNotContainsString($rawToken1, $auditPayloads);

        // 2. Initiate second email change -> supersedes token1
        $this->actingAs($customer)->patch('/customer/profile', [
            'name' => $customer->name,
            'email' => $newEmail2,
            'phone' => $customer->phone,
        ])->assertRedirect('/customer/profile');

        $capturedUrl2 = null;
        Mail::assertSent(CustomerEmailChangeConfirmMailable::class, function (CustomerEmailChangeConfirmMailable $mail) use ($newEmail2, &$capturedUrl2) {
            if ($mail->hasTo($newEmail2)) {
                $capturedUrl2 = $mail->confirmUrl;
                return true;
            }
            return false;
        });
        $rawToken2 = basename(parse_url($capturedUrl2, PHP_URL_PATH));

        $request1->refresh();
        $this->assertNotNull($request1->invalidated_at);

        // Superseded token1 cannot be confirmed
        $this->actingAs($customer)->get("/customer/email-change/{$rawToken1}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/ConfirmEmailChange')->where('valid', false));
        $this->actingAs($customer)->post("/customer/email-change/{$rawToken1}")
            ->assertSessionHasErrors('token');
        $this->assertSame($originalEmail, $customer->fresh()->email);

        // 3. Wrong customer gets 403 on both GET and POST
        $this->actingAs($otherCustomer)->get("/customer/email-change/{$rawToken2}")->assertStatus(403);
        $this->actingAs($otherCustomer)->post("/customer/email-change/{$rawToken2}")->assertStatus(403);

        // 4. GET landing page checks token WITHOUT mutating email
        $this->actingAs($customer)->get("/customer/email-change/{$rawToken2}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Customer/ConfirmEmailChange')
                ->where('valid', true)
                ->where('pending_new_email', $newEmail2)
            );
        $this->assertSame($originalEmail, $customer->fresh()->email);

        // 5. Explicit POST commits new email and consumes token
        $this->actingAs($customer)->post("/customer/email-change/{$rawToken2}")
            ->assertRedirect('/customer/profile');

        $customer->refresh();
        $this->assertSame($newEmail2, $customer->email);
        $this->assertNotNull($customer->email_verified_at);

        // 6. Token is single-use
        $this->actingAs($customer)->post("/customer/email-change/{$rawToken2}")
            ->assertSessionHasErrors('token');

        // 7. Expired token rejected
        $expiredRaw = bin2hex(random_bytes(32));
        EmailChangeRequest::create([
            'user_id' => $customer->id,
            'current_email' => $customer->email,
            'new_email' => 'expired.' . Str::lower(Str::random(5)) . '@example.com',
            'token_hash' => hash('sha256', $expiredRaw),
            'expires_at' => now()->subMinutes(5),
        ]);
        $this->actingAs($customer)->get("/customer/email-change/{$expiredRaw}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('valid', false));
        $this->actingAs($customer)->post("/customer/email-change/{$expiredRaw}")
            ->assertSessionHasErrors('token');
    }

    public function test_duplicate_email_rejected_and_staff_blocked_from_customer_profile_routes(): void
    {
        $customer = $this->makeCustomer();
        $existing = $this->makeCustomer(['email' => 'taken.' . Str::lower(Str::random(5)) . '@example.com']);

        $this->actingAs($customer)->patch('/customer/profile', [
            'name' => $customer->name,
            'email' => $existing->email,
            'phone' => $customer->phone,
        ])->assertSessionHasErrors('email');

        foreach (['owner', 'sales', 'technician'] as $role) {
            $staff = $this->makeStaff($role);
            $this->actingAs($staff)->get('/customer/profile')->assertStatus(403);
            $this->actingAs($staff)->patch('/customer/profile', [
                'name' => 'Bad Staff',
                'email' => 'staff.change@example.com',
                'phone' => '08031234567',
            ])->assertStatus(403);
        }
    }

    public function test_guest_password_reset_flow_and_expired_token_rejection(): void
    {
        Mail::fake();
        $customer = $this->makeCustomer(['email' => 'reset.customer.' . Str::lower(Str::random(5)) . '@example.com']);

        // Guest form loads cleanly
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/ForgotPassword'));

        // Non-existent email gets generic non-enumerating success and sends no mail
        $this->post('/forgot-password', ['email' => 'nobody.here@example.com'])
            ->assertSessionHas('success');
        Mail::assertNothingSent();

        // Active account receives CustomerPasswordResetMailable with 60-min expiry
        $this->post('/forgot-password', ['email' => $customer->email])
            ->assertSessionHas('success');

        $resetUrl = null;
        Mail::assertSent(CustomerPasswordResetMailable::class, function (CustomerPasswordResetMailable $mail) use ($customer, &$resetUrl) {
            $resetUrl = $mail->resetUrl;
            return $mail->hasTo($customer->email) && $mail->expiresMinutes === 60;
        });
        $this->assertNotNull($resetUrl);

        $tokenPath = parse_url($resetUrl, PHP_URL_PATH);
        $rawToken = basename($tokenPath);

        // Audit logs must not expose raw reset token
        $auditText = AuditLog::where('user_id', $customer->id)->pluck('new_values')->map(fn ($v) => json_encode($v))->implode(' ');
        $this->assertStringNotContainsString($rawToken, $auditText);

        // Show reset form
        $this->get($resetUrl)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/ResetPassword')->where('token', $rawToken));

        // Reset password succeeds
        $this->post('/reset-password', [
            'token' => $rawToken,
            'email' => $customer->email,
            'password' => 'NewStrongPass#2026',
            'password_confirmation' => 'NewStrongPass#2026',
        ])->assertRedirect('/login');

        $customer->refresh();
        $this->assertTrue(Hash::check('NewStrongPass#2026', $customer->password));

        // Single-use token: second attempt fails
        $this->post('/reset-password', [
            'token' => $rawToken,
            'email' => $customer->email,
            'password' => 'AnotherStrongPass#2026',
            'password_confirmation' => 'AnotherStrongPass#2026',
        ])->assertSessionHasErrors('email');

        // Expired token (>60 minutes) rejected
        $expiredToken = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $customer->email],
            ['token' => Hash::make($expiredToken), 'created_at' => now()->subMinutes(75)]
        );
        $this->post('/reset-password', [
            'token' => $expiredToken,
            'email' => $customer->email,
            'password' => 'ExpiredAttempt#2026',
            'password_confirmation' => 'ExpiredAttempt#2026',
        ])->assertSessionHasErrors('email');
    }

    public function test_deactivated_customer_cannot_request_or_complete_password_reset(): void
    {
        Mail::fake();
        $inactiveCustomer = $this->makeCustomer([
            'email' => 'inactive.customer.' . Str::lower(Str::random(5)) . '@example.com',
            'is_active' => false,
        ]);

        // Inactive account receives generic message without dispatching reset email
        $this->post('/forgot-password', ['email' => $inactiveCustomer->email])
            ->assertSessionHas('success');
        Mail::assertNothingSent();

        // Deactivated customer blocked even with valid token in table
        $inactiveToken = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $inactiveCustomer->email],
            ['token' => Hash::make($inactiveToken), 'created_at' => now()]
        );
        $inactiveResetResponse = $this->post('/reset-password', [
            'token' => $inactiveToken,
            'email' => $inactiveCustomer->email,
            'password' => 'BlockedInactive#2026',
            'password_confirmation' => 'BlockedInactive#2026',
        ]);
        $inactiveResetResponse->assertStatus(302);
        $inactiveResetResponse->assertSessionHasErrors('email');
    }

    public function test_staff_accounts_are_excluded_from_customer_password_reset_workflow(): void
    {
        Mail::fake();

        foreach (['owner', 'sales', 'technician'] as $role) {
            $staff = $this->makeStaff($role);

            // Forgot password returns non-enumerating success without dispatching reset email or creating token
            $this->post('/forgot-password', ['email' => $staff->email])
                ->assertSessionHas('success');

            $this->assertDatabaseMissing('password_reset_tokens', ['email' => $staff->email]);
            Mail::assertNothingSent();

            // Even with a manually inserted reset token, staff reset is refused
            $staffToken = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $staff->email],
                ['token' => Hash::make($staffToken), 'created_at' => now()]
            );

            $resetResponse = $this->post('/reset-password', [
                'token' => $staffToken,
                'email' => $staff->email,
                'password' => 'StaffBypassAttempt#2026',
                'password_confirmation' => 'StaffBypassAttempt#2026',
            ]);
            $resetResponse->assertStatus(302);
            $resetResponse->assertSessionHasErrors('email');
            $this->assertFalse(Hash::check('StaffBypassAttempt#2026', $staff->fresh()->password));
        }
    }

    public function test_authenticated_customer_password_change_requires_current_password_and_logs_without_secrets(): void
    {
        $customer = $this->makeCustomer([
            'password' => Hash::make('OldSecret#123'),
        ]);

        // Wrong current password rejected
        $this->actingAs($customer)->patch('/customer/profile/password', [
            'current_password' => 'WrongPassword#999',
            'password' => 'NewSecret#456',
            'password_confirmation' => 'NewSecret#456',
        ])->assertSessionHasErrors('current_password');

        // Same password rejected
        $this->actingAs($customer)->patch('/customer/profile/password', [
            'current_password' => 'OldSecret#123',
            'password' => 'OldSecret#123',
            'password_confirmation' => 'OldSecret#123',
        ])->assertSessionHasErrors('password');

        // Valid change succeeds
        $this->actingAs($customer)->patch('/customer/profile/password', [
            'current_password' => 'OldSecret#123',
            'password' => 'BrandNewSecret#789',
            'password_confirmation' => 'BrandNewSecret#789',
        ])->assertRedirect('/customer/profile');

        $customer->refresh();
        $this->assertTrue(Hash::check('BrandNewSecret#789', $customer->password));

        $logs = AuditLog::where('action', 'customer.password_updated')
            ->where('user_id', $customer->id)
            ->get();
        $this->assertCount(1, $logs);
        $serialized = json_encode($logs->first()->toArray());
        $this->assertStringNotContainsString('OldSecret#123', $serialized);
        $this->assertStringNotContainsString('BrandNewSecret#789', $serialized);
    }

    public function test_delivery_address_book_crud_default_rules_ownership_and_order_snapshot_immutability(): void
    {
        $customerA = $this->makeCustomer();
        $customerB = $this->makeCustomer();

        // Create historical delivery order BEFORE address book changes
        $historicalOrder = Order::create([
            'reference' => 'ASH-' . date('Ymd') . '-H100',
            'user_id' => $customerA->id,
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'customer_phone' => '08030009999',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'No. 14 Historical Barnawa Road, Kaduna',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'subtotal_kobo' => 45000000,
            'delivery_fee_kobo' => 250000,
            'total_amount_kobo' => 45250000,
            'receiving_bank_name' => 'SAMPLE Bank Kaduna',
            'receiving_account_name' => 'ASATECHUB SAMPLE',
            'receiving_account_number' => '0123456789',
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        // First address automatically becomes default
        $this->actingAs($customerA)->post('/customer/addresses', [
            'label' => 'Home',
            'full_address' => 'Plot 9 Malali GRA, Kaduna',
            'delivery_phone' => '08031234567',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => false,
        ])->assertRedirect('/customer/addresses');

        $addr1 = CustomerAddress::where('user_id', $customerA->id)->where('label', 'Home')->firstOrFail();
        $this->assertTrue($addr1->is_default);

        // Second address marked default unsets addr1
        $this->actingAs($customerA)->post('/customer/addresses', [
            'label' => 'Office',
            'full_address' => 'Suite 12 Ahmadu Bello Way, Kaduna',
            'delivery_phone' => '08098765432',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => true,
        ])->assertRedirect('/customer/addresses');

        $addr1->refresh();
        $addr2 = CustomerAddress::where('user_id', $customerA->id)->where('label', 'Office')->firstOrFail();
        $this->assertFalse($addr1->is_default);
        $this->assertTrue($addr2->is_default);

        // Deleting default while alternatives exist is blocked
        $this->actingAs($customerA)->delete("/customer/addresses/{$addr2->id}")
            ->assertSessionHasErrors('address');
        $this->assertDatabaseHas('customer_addresses', ['id' => $addr2->id]);

        // Update non-default address and set it back to default
        $this->actingAs($customerA)->patch("/customer/addresses/{$addr1->id}", [
            'label' => 'Home Updated',
            'full_address' => 'Plot 9B Malali GRA, Kaduna',
            'delivery_phone' => '08031234568',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => false,
        ])->assertRedirect('/customer/addresses');

        $this->actingAs($customerA)->post("/customer/addresses/{$addr1->id}/default")
            ->assertRedirect('/customer/addresses');
        $this->assertTrue($addr1->fresh()->is_default);
        $this->assertFalse($addr2->fresh()->is_default);

        // Cross-customer and staff isolation (403)
        $this->actingAs($customerB)->patch("/customer/addresses/{$addr1->id}", [
            'label' => 'Hijack',
            'full_address' => 'No. 1 Hijack Street, Kaduna',
            'delivery_phone' => '08031234567',
        ])->assertStatus(403);
        $this->actingAs($customerB)->post("/customer/addresses/{$addr1->id}/default")->assertStatus(403);
        $this->actingAs($customerB)->delete("/customer/addresses/{$addr1->id}")->assertStatus(403);

        foreach (['owner', 'sales', 'technician'] as $role) {
            $staff = $this->makeStaff($role);
            $this->actingAs($staff)->get('/customer/addresses')->assertStatus(403);
            $this->actingAs($staff)->post('/customer/addresses', [
                'label' => 'Staff Try',
                'full_address' => 'No. 5 Staff Street, Kaduna',
                'delivery_phone' => '08031234567',
            ])->assertStatus(403);
        }

        // Delete non-default addr2, then delete sole remaining addr1
        $this->actingAs($customerA)->delete("/customer/addresses/{$addr2->id}")->assertRedirect('/customer/addresses');
        $this->actingAs($customerA)->delete("/customer/addresses/{$addr1->id}")->assertRedirect('/customer/addresses');
        $this->assertDatabaseCount('customer_addresses', 0);

        // Historical order delivery address remains untouched
        $historicalOrder->refresh();
        $this->assertSame('No. 14 Historical Barnawa Road, Kaduna', $historicalOrder->delivery_address);
        $this->assertSame('08030009999', $historicalOrder->customer_phone);
    }

    public function test_checkout_prefills_from_default_address_and_accepts_per_order_override_without_mutating_saved_address(): void
    {
        Mail::fake();
        Queue::fake();
        $this->seedConfiguredBankAndDelivery();

        $customer = $this->makeCustomer();
        $product = $this->makeSellableProduct(4);

        $defaultAddr = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Primary Office',
            'full_address' => '22 Yakubu Gowon Way, Kaduna',
            'delivery_phone' => '08035554444',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => true,
        ]);

        // GET /checkout supplies savedAddresses, defaultAddress, and customerDefaults
        $this->actingAs($customer)->get('/checkout')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Storefront/Checkout')
                ->has('savedAddresses', 1)
                ->where('defaultAddress.id', $defaultAddr->id)
                ->where('customerDefaults.delivery_address', '22 Yakubu Gowon Way, Kaduna')
                ->where('customerDefaults.delivery_phone', '08035554444')
            );

        // POST /checkout with edited per-order delivery address
        $this->actingAs($customer)->post('/checkout', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '08090001122',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Temporary Site B, Kawo New Extension, Kaduna',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'idempotency_key' => 'stage51-prefill-override-1',
        ])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame('Temporary Site B, Kawo New Extension, Kaduna', $order->delivery_address);
        $this->assertSame('22 Yakubu Gowon Way, Kaduna', $defaultAddr->fresh()->full_address);
    }

    public function test_notification_policy_exposes_no_unwired_toggles_and_mandatory_emails_dispatch_with_preference_flags_enabled_or_disabled(): void
    {
        Queue::fake();

        $enabledCustomer = $this->makeCustomer([
            'optional_order_updates_email' => true,
            'optional_service_updates_email' => true,
        ]);
        $disabledCustomer = $this->makeCustomer([
            'optional_order_updates_email' => false,
            'optional_service_updates_email' => false,
        ]);

        // Unwired preference endpoint is removed; Profile displays policy honestly without inactive checkboxes
        $this->actingAs($enabledCustomer)->patch('/customer/profile/notifications', [
            'optional_order_updates_email' => false,
            'optional_service_updates_email' => false,
        ])->assertStatus(404);

        $this->actingAs($enabledCustomer)->get('/customer/profile')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Customer/Profile')
                ->where('channel_status.optional_preference_controls_active', false)
                ->where('channel_status.outbound_whatsapp_ready', false)
                ->where('channel_status.marketing_enabled', false)
                ->missing('preferences')
            );

        // Mandatory transactional order notifications dispatch cleanly whether preference flags are enabled or disabled
        foreach ([['suffix' => 'EN', 'user' => $enabledCustomer], ['suffix' => 'DIS', 'user' => $disabledCustomer]] as $case) {
            $order = Order::create([
                'reference' => 'ASH-' . date('Ymd') . "-M100{$case['suffix']}",
                'user_id' => $case['user']->id,
                'customer_name' => $case['user']->name,
                'customer_email' => $case['user']->email,
                'customer_phone' => $case['user']->phone,
                'fulfilment_type' => 'collection',
                'subtotal_kobo' => 45000000,
                'delivery_fee_kobo' => 0,
                'total_amount_kobo' => 45000000,
                'receiving_bank_name' => 'SAMPLE Bank Kaduna',
                'receiving_account_name' => 'ASATECHUB SAMPLE',
                'receiving_account_number' => '0123456789',
                'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
                'evidence_review_status' => Order::EVIDENCE_NONE,
                'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
                'stock_reservation_status' => Order::STOCK_RESERVED,
                'expires_at' => now()->addHours(24),
            ]);

            $placed = app(OrderNotificationService::class)->notifyOrderPlaced($order);
            $verified = app(OrderNotificationService::class)->notifyPaymentVerified($order);
            $expired = app(OrderNotificationService::class)->notifyOrderExpired($order);

            $this->assertInstanceOf(OrderNotification::class, $placed);
            $this->assertInstanceOf(OrderNotification::class, $verified);
            $this->assertInstanceOf(OrderNotification::class, $expired);
        }

        Queue::assertPushed(SendOrderNotificationJob::class, 6);
    }

    public function test_empty_and_error_state_views_present_approved_stage51_guidance(): void
    {
        $customer = $this->makeCustomer();

        // Empty search in /shop renders search term + guidance
        $this->get('/shop?search=NonExistentLaptopXYZ')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Storefront/Shop')
                ->where('filters.search', 'NonExistentLaptopXYZ')
                ->where('products.total', 0)
            );

        // Customer portal empty orders, empty services, empty addresses load cleanly
        $this->actingAs($customer)->get('/customer/orders')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Orders')->where('orders.total', 0));
        $this->actingAs($customer)->get('/customer/services')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Services')->where('jobs.total', 0));
        $this->actingAs($customer)->get('/customer/addresses')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Customer/Addresses')->has('saved_addresses', 0));

        // Verify TSX sources enforce Stage 5.1 empty/expired/out-of-stock/error guidance without banned Notify Me
        $ordersTsx = file_get_contents(resource_path('js/Pages/Customer/Orders.tsx'));
        $shopTsx = file_get_contents(resource_path('js/Pages/Storefront/Shop.tsx'));
        $productDetailTsx = file_get_contents(resource_path('js/Pages/Storefront/ProductDetail.tsx'));
        $orderDetailTsx = file_get_contents(resource_path('js/Pages/Storefront/OrderDetail.tsx'));

        $this->assertStringContainsString('Track by ASH Reference', $ordersTsx);
        $this->assertStringContainsString('No products found matching', $shopTsx);
        $this->assertStringContainsString('Browse Similar', $productDetailTsx);
        $this->assertStringNotContainsString('Notify Me', $productDetailTsx);
        $this->assertStringContainsString('Do NOT pay using expired reference', $orderDetailTsx);
        $this->assertStringContainsString('Order Expired', $orderDetailTsx);
        $this->assertStringContainsString('Check your connection', $orderDetailTsx);
    }
}
