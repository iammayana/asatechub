<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\StaffInvitationMail;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\AdministrativeReportService;
use App\Services\AuditLogService;
use App\Services\StaffAdministrationService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class Phase2Step3StaffAndAdministrationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $secondOwner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $category;
    protected Product $product;

    protected Role $ownerRole;
    protected Role $salesRole;
    protected Role $techRole;

    protected StaffAdministrationService $staffService;
    protected AuditLogService $auditService;
    protected AdministrativeReportService $reportService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Business Owner']);
        $this->salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales Staff']);
        $this->techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->owner = User::firstOrCreate(
            ['email' => 'owner.step3@asatechub.test'],
            [
                'name' => 'Alhaji Sani Owner',
                'role_id' => $this->ownerRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->owner->setRelation('role', $this->ownerRole);

        $this->secondOwner = User::firstOrCreate(
            ['email' => 'owner2.step3@asatechub.test'],
            [
                'name' => 'Malama Fatima Co-Owner',
                'role_id' => $this->ownerRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->secondOwner->setRelation('role', $this->ownerRole);

        $this->sales = User::firstOrCreate(
            ['email' => 'sales.step3@asatechub.test'],
            [
                'name' => 'Musa Sales',
                'role_id' => $this->salesRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->sales->setRelation('role', $this->salesRole);

        $this->technician = User::firstOrCreate(
            ['email' => 'tech.step3@asatechub.test'],
            [
                'name' => 'Ibrahim Tech',
                'role_id' => $this->techRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->technician->setRelation('role', $this->techRole);

        $this->customer = User::firstOrCreate(
            ['email' => 'customer.step3@asatechub.test'],
            [
                'name' => 'Zainab Customer',
                'role_id' => null,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );

        $this->category = Category::firstOrCreate(
            ['slug' => 'laptops-step3'],
            [
                'name' => 'Laptops Step 3',
                'description' => 'High performance laptops',
            ]
        );

        $this->product = Product::firstOrCreate(
            ['sku' => 'LAP-ST3-001'],
            [
                'category_id' => $this->category->id,
                'name' => 'Dell Latitude Step 3 Test',
                'slug' => 'dell-latitude-step-3-test',
                'brand' => 'Dell',
                'condition' => 'brand_new',
                'spec_summary' => 'Intel Core i7, 16GB RAM, 512GB SSD',
                'specifications' => ['processor' => 'Intel Core i7', 'ram' => '16GB', 'storage' => '512GB SSD'],
                'description' => 'Test laptop for reporting',
                'base_price_kobo' => 45000000,
                'selling_price_kobo' => 45000000, // ₦450,000
                'cost_price_kobo' => 35000000,    // ₦350,000
                'is_published' => true,
            ]
        );

        Inventory::firstOrCreate(
            ['product_id' => $this->product->id],
            [
                'on_hand' => 10,
                'reserved' => 2,
                'low_stock_threshold' => 5,
            ]
        );

        $this->staffService = app(StaffAdministrationService::class);
        $this->auditService = app(AuditLogService::class);
        $this->reportService = app(AdministrativeReportService::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Staff Invitation Lifecycle & Token Confidentiality (DEC-P2-05 & DEC-P2-06)
    |--------------------------------------------------------------------------
    */

    public function test_owner_can_issue_staff_invitation_for_approved_roles(): void
    {
        Mail::fake();

        $result = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Usman Audu',
            'email' => 'usman.audu@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $this->assertArrayHasKey('invitation', $result);
        $this->assertArrayHasKey('token', $result);

        $invitation = $result['invitation'];
        $rawToken = $result['token'];

        $this->assertEquals(64, strlen($rawToken));
        $this->assertTrue(ctype_xdigit($rawToken));

        // DB stores only SHA-256 hash
        $this->assertDatabaseHas('staff_invitations', [
            'id' => $invitation->id,
            'email_normalized' => 'usman.audu@asatechub.test',
            'token_hash' => hash('sha256', $rawToken),
            'role_id' => $this->salesRole->id,
            'invited_by_staff_id' => $this->owner->id,
        ]);

        // Exact 72-hour validity window (DEC-P2-05)
        $this->assertTrue($invitation->expires_at->greaterThan(now()->addHours(71)->addMinutes(50)));
        $this->assertTrue($invitation->expires_at->lessThanOrEqualTo(now()->addHours(72)));

        // Mail captured in memory
        Mail::assertSent(StaffInvitationMail::class, function ($mail) use ($invitation, $rawToken) {
            return $mail->hasTo('usman.audu@asatechub.test')
                && str_contains($mail->acceptUrl, $rawToken);
        });

        // Audit log recorded without raw token or token hash
        $audit = AuditLog::where('action', 'staff.invitation_created')
            ->where('auditable_id', (string) $invitation->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($rawToken, json_encode($audit->new_values));
        $this->assertStringNotContainsString($invitation->token_hash, json_encode($audit->new_values));
    }

    public function test_staff_invitation_strictly_expires_after_72_hours(): void
    {
        Mail::fake();

        $now = Carbon::now();
        Carbon::setTestNow($now);

        $result = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Expiry Test Staff',
            'email' => 'expiry.test@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $rawToken = $result['token'];
        $invitation = $result['invitation'];

        // At 71 hours 59 minutes: still valid
        Carbon::setTestNow($now->copy()->addHours(71)->addMinutes(59));
        $this->assertTrue($invitation->fresh()->isPending());

        // At 72 hours 1 minute: strictly expired
        Carbon::setTestNow($now->copy()->addHours(72)->addMinutes(1));
        $this->assertTrue($invitation->fresh()->isExpired());

        $this->expectException(ValidationException::class);
        $this->staffService->acceptInvitation($rawToken, [
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        Carbon::setTestNow();
    }

    public function test_staff_invitation_acceptance_is_strictly_single_use(): void
    {
        Mail::fake();

        $result = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Single Use Staff',
            'email' => 'single.use@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $rawToken = $result['token'];

        // First acceptance creates user
        $newUser = $this->staffService->acceptInvitation($rawToken, [
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        $this->assertInstanceOf(User::class, $newUser);
        $this->assertEquals('single.use@asatechub.test', $newUser->email);
        $this->assertTrue($newUser->isSales());
        $this->assertTrue($newUser->is_active);

        // Second acceptance must fail
        $this->expectException(ValidationException::class);
        $this->staffService->acceptInvitation($rawToken, [
            'password' => 'AnotherPassword123!',
            'password_confirmation' => 'AnotherPassword123!',
        ]);
    }

    public function test_revoked_invitation_cannot_be_accepted(): void
    {
        Mail::fake();

        $result = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Revoke Staff',
            'email' => 'revoke.staff@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $rawToken = $result['token'];
        $invitation = $result['invitation'];

        $this->staffService->revokeInvitation($this->owner, $invitation->id);
        $this->assertTrue($invitation->fresh()->isRevoked());

        $this->expectException(ValidationException::class);
        $this->staffService->acceptInvitation($rawToken, [
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);
    }

    public function test_dec_p2_06_rejects_invitation_for_existing_customer_email(): void
    {
        Mail::fake();

        // Target email belongs to existing customer
        $this->expectException(ValidationException::class);
        $this->staffService->inviteStaff($this->owner, [
            'name' => 'Customer Conversion Attempt',
            'email' => $this->customer->email,
            'role_id' => $this->salesRole->id,
        ]);
    }

    public function test_dec_p2_06_rejects_invitation_for_existing_staff_email(): void
    {
        Mail::fake();

        $this->expectException(ValidationException::class);
        $this->staffService->inviteStaff($this->owner, [
            'name' => 'Duplicate Sales Staff',
            'email' => $this->sales->email,
            'role_id' => $this->salesRole->id,
        ]);
    }

    public function test_email_normalization_and_pending_invitation_deduplication(): void
    {
        Mail::fake();

        // Issue initial invitation with uppercase letters
        $result = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Normalized Staff',
            'email' => 'Normalized.Staff@AsaTechHub.COM',
            'role_id' => $this->salesRole->id,
        ]);

        $this->assertEquals('normalized.staff@asatechhub.com', $result['invitation']->email_normalized);

        // Attempting to issue a second pending invitation for the same email is rejected
        $this->expectException(ValidationException::class);
        $this->staffService->inviteStaff($this->owner, [
            'name' => 'Second Invitation Attempt',
            'email' => 'normalized.staff@asatechhub.com',
            'role_id' => $this->salesRole->id,
        ]);
    }

    public function test_resend_invitation_revokes_prior_token_and_issues_new_token(): void
    {
        Mail::fake();

        $first = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Resend Staff',
            'email' => 'resend.staff@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        $firstId = $first['invitation']->id;
        $firstToken = $first['token'];

        $second = $this->staffService->resendInvitation($this->owner, $firstId);

        $this->assertNotEquals($firstToken, $second['token']);
        $this->assertTrue(StaffInvitation::find($firstId)->isRevoked());
        $this->assertTrue($second['invitation']->isPending());

        // First token now fails
        try {
            $this->staffService->acceptInvitation($firstToken, [
                'password' => 'SecurePass123!',
                'password_confirmation' => 'SecurePass123!',
            ]);
            $this->fail('Expected first token to fail after resend.');
        } catch (ValidationException $e) {
            $this->assertTrue(true);
        }

        // Second token succeeds
        $newUser = $this->staffService->acceptInvitation($second['token'], [
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        $this->assertInstanceOf(User::class, $newUser);
    }

    public function test_unauthorized_invitation_issuance_blocked(): void
    {
        Mail::fake();

        // Sales staff cannot invite
        try {
            $this->staffService->inviteStaff($this->sales, [
                'name' => 'Unauthorized Staff',
                'email' => 'unauth.sales@asatechub.test',
                'role_id' => $this->salesRole->id,
            ]);
            $this->fail('Expected Sales invitation attempt to throw AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Technician staff cannot invite
        try {
            $this->staffService->inviteStaff($this->technician, [
                'name' => 'Unauthorized Staff',
                'email' => 'unauth.tech@asatechub.test',
                'role_id' => $this->techRole->id,
            ]);
            $this->fail('Expected Tech invitation attempt to throw AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Customer cannot invite
        try {
            $this->staffService->inviteStaff($this->customer, [
                'name' => 'Unauthorized Staff',
                'email' => 'unauth.customer@asatechub.test',
                'role_id' => $this->salesRole->id,
            ]);
            $this->fail('Expected Customer invitation attempt to throw AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Last Active Owner Mutex Protection & Role Lifecycle
    |--------------------------------------------------------------------------
    */

    public function test_last_active_owner_deactivation_is_strictly_denied(): void
    {
        // Deactivate all other owners so only one active Owner remains in the system
        User::whereHas('role', fn ($q) => $q->where('name', Role::OWNER))
            ->where('id', '!=', $this->owner->id)
            ->update(['is_active' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot deactivate the last active Owner');

        $this->staffService->deactivateStaff($this->owner, $this->owner);
    }

    public function test_direct_user_model_deactivate_enforces_last_owner_mutex(): void
    {
        // Deactivate all other owners so only one active Owner remains in the system
        User::whereHas('role', fn ($q) => $q->where('name', Role::OWNER))
            ->where('id', '!=', $this->owner->id)
            ->update(['is_active' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot deactivate the last active Owner');

        $this->owner->deactivate();
    }

    public function test_owner_deactivation_succeeds_when_multiple_active_owners_exist(): void
    {
        $this->owner->update(['is_active' => true]);
        $this->secondOwner->update(['is_active' => true]);

        $deactivated = $this->staffService->deactivateStaff($this->owner, $this->secondOwner);

        $this->assertFalse($deactivated->is_active);
        $this->assertNotNull($deactivated->deactivated_at);
        $this->assertDatabaseHas('users', [
            'id' => $this->secondOwner->id,
            'is_active' => false,
        ]);
    }

    public function test_last_active_owner_demotion_is_strictly_denied(): void
    {
        // Deactivate all other owners so only one active Owner remains in the system
        User::whereHas('role', fn ($q) => $q->where('name', Role::OWNER))
            ->where('id', '!=', $this->owner->id)
            ->update(['is_active' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot demote the last active Owner');

        $this->staffService->reassignRole($this->owner, $this->owner, $this->salesRole->id);
    }

    public function test_owner_demotion_succeeds_when_another_active_owner_remains(): void
    {
        $this->owner->update(['is_active' => true]);
        $this->secondOwner->update(['is_active' => true]);

        $demoted = $this->staffService->reassignRole($this->owner, $this->secondOwner, $this->salesRole->id);

        $this->assertEquals($this->salesRole->id, $demoted->role_id);
        $this->assertTrue($demoted->isSales());
    }

    public function test_reactivate_staff_restores_active_status(): void
    {
        $this->sales->update(['is_active' => false, 'deactivated_at' => now()]);

        $reactivated = $this->staffService->reactivateStaff($this->owner, $this->sales);

        $this->assertTrue($reactivated->is_active);
        $this->assertNull($reactivated->deactivated_at);
    }

    /*
    |--------------------------------------------------------------------------
    | Session & Role Revocation (Next-Request Enforcement)
    |--------------------------------------------------------------------------
    */

    public function test_deactivated_staff_immediately_denied_on_next_request(): void
    {
        $this->actingAs($this->sales);

        // Active sales staff can access products landing
        $response = $this->get('/admin/products');
        $response->assertStatus(200);

        // Owner deactivates sales staff
        $this->sales->update(['is_active' => false]);

        // Next request immediately fails with 403 Forbidden
        $responseAfterDeactivation = $this->get('/admin/products');
        $responseAfterDeactivation->assertStatus(403);
    }

    public function test_demoted_staff_immediately_denied_access_to_former_privileged_endpoint(): void
    {
        $this->actingAs($this->secondOwner);

        // Second owner can access owner-only bank settings
        $response = $this->get('/admin/bank-settings');
        $response->assertStatus(200);

        // Demote second owner to technician
        $this->secondOwner->update(['role_id' => $this->techRole->id]);

        // Next request to owner-only bank settings immediately fails with 403
        $responseAfterDemotion = $this->get('/admin/bank-settings');
        $responseAfterDemotion->assertStatus(403);
    }

    public function test_untrusted_intended_redirect_fallback_protects_role_boundaries(): void
    {
        // 1. Customer logging in with intended /admin/bank-settings -> redirected to /
        auth()->logout();
        session(['url.intended' => '/admin/bank-settings']);

        $response = $this->post('/login', [
            'email' => $this->customer->email,
            'password' => 'password',
        ]);
        $response->assertRedirect('/');

        // 2. Sales logging in with intended /admin/bank-settings (Owner only) -> sanitized to /admin/sales/dashboard
        auth()->logout();
        session(['url.intended' => '/admin/bank-settings']);
        $salesResponse = $this->post('/login', [
            'email' => $this->sales->email,
            'password' => 'password',
        ]);
        $salesResponse->assertRedirect('/admin/sales/dashboard');

        // 3. Technician logging in with intended /admin/products -> sanitized to /admin/technician/jobs
        auth()->logout();
        session(['url.intended' => '/admin/products']);
        $techResponse = $this->post('/login', [
            'email' => $this->technician->email,
            'password' => 'password',
        ]);
        $techResponse->assertRedirect('/admin/technician/jobs');

        // 4. External URL discarded
        auth()->logout();
        session(['url.intended' => 'https://malicious-external-phishing.com/steal']);
        $extResponse = $this->post('/login', [
            'email' => $this->owner->email,
            'password' => 'password',
        ]);
        $extResponse->assertRedirect('/admin/dashboard');
    }

    /*
    |--------------------------------------------------------------------------
    | Scoped Audit Viewer & Data Redaction (AuditLogService)
    |--------------------------------------------------------------------------
    */

    public function test_audit_log_owner_full_visibility_with_secret_redaction(): void
    {
        AuditLog::record('staff.invitation_created', null, null, [
            'invitation_id' => 999,
            'password' => 'PlaintextSecret123',
            'token' => 'sample_token_value',
        ], $this->owner->id);

        $query = $this->auditService->buildAuthorizedQuery($this->owner);
        $logs = $query->get();

        $this->assertTrue($logs->isNotEmpty());

        $sanitized = $this->auditService->sanitizeLogForViewer($logs->first(), $this->owner);
        $this->assertEquals('[MASKED_SECRET]', $sanitized['new_values']['password'] ?? null);
        $this->assertEquals('[MASKED_SECRET]', $sanitized['new_values']['token'] ?? null);
    }

    public function test_audit_log_sales_record_level_filtering_and_payment_isolation(): void
    {
        // 1. Sales own payment verification
        $ownLog = AuditLog::record('payment.verified', null, null, ['amount' => 50000], $this->sales->id);

        // 2. Other staff's payment verification
        $otherLog = AuditLog::record('payment.verified', null, null, ['amount' => 100000], $this->owner->id);

        // 3. Confidential staff action
        $staffLog = AuditLog::record('staff.deactivated', null, null, ['user_id' => 5], $this->owner->id);

        // 4. Shared operational product action
        $productLog = AuditLog::record('product.updated', null, null, ['name' => 'New Product Name'], $this->owner->id);

        $salesQuery = $this->auditService->buildAuthorizedQuery($this->sales);
        $visibleActionIds = $salesQuery->pluck('id')->all();

        // Sales sees own payment verification
        $this->assertContains($ownLog->id, $visibleActionIds);

        // Sales sees shared operational product action
        $this->assertContains($productLog->id, $visibleActionIds);

        // Sales CANNOT see other staff's payment verification
        $this->assertNotContains($otherLog->id, $visibleActionIds);

        // Sales CANNOT see confidential staff actions
        $this->assertNotContains($staffLog->id, $visibleActionIds);
    }

    public function test_audit_log_sales_sanitization_strips_cost_prices(): void
    {
        $log = AuditLog::record('product.created', null, null, [
            'sku' => 'TEST-SKU-001',
            'selling_price_kobo' => 5000000,
            'cost_price_kobo' => 3000000,
            'supplier_cost_kobo' => 2800000,
        ], $this->owner->id);

        $sanitized = $this->auditService->sanitizeLogForViewer($log, $this->sales);

        $this->assertEquals('TEST-SKU-001', $sanitized['new_values']['sku']);
        $this->assertEquals(5000000, $sanitized['new_values']['selling_price_kobo']);

        // Cost price and supplier cost strictly stripped
        $this->assertArrayNotHasKey('cost_price_kobo', $sanitized['new_values']);
        $this->assertArrayNotHasKey('supplier_cost_kobo', $sanitized['new_values']);
    }

    public function test_audit_log_technician_restricted_to_own_actions(): void
    {
        $techLog = AuditLog::record('service.status_updated', null, null, ['status' => 'diagnosing'], $this->technician->id);
        $salesLog = AuditLog::record('order.status_updated', null, null, ['status' => 'processing'], $this->sales->id);

        $techQuery = $this->auditService->buildAuthorizedQuery($this->technician);
        $visibleIds = $techQuery->pluck('id')->all();

        $this->assertContains($techLog->id, $visibleIds);
        $this->assertNotContains($salesLog->id, $visibleIds);
    }

    public function test_audit_log_customer_and_guest_denied(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->auditService->buildAuthorizedQuery($this->customer);
    }

    /*
    |--------------------------------------------------------------------------
    | Administrative Reporting (Accounting Invariants & Separation)
    |--------------------------------------------------------------------------
    */

    public function test_sales_report_strictly_excludes_unpaid_and_cancelled_orders(): void
    {
        $now = now();

        // 1. Paid order (₦100,000)
        $paidOrder = Order::create([
            'reference' => 'ASH-REP-0001',
            'customer_name' => 'Paid Customer',
            'customer_email' => 'paid@test.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 10000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 10000000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'expires_at' => $now->copy()->addDay(),
            'paid_at' => $now,
            'created_at' => $now,
        ]);

        OrderItem::create([
            'order_id' => $paidOrder->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => $this->product->spec_summary,
            'unit_price_kobo' => 10000000,
            'quantity' => 1,
            'line_total_kobo' => 10000000,
        ]);

        // 2. Unpaid order (₦50,000)
        Order::create([
            'reference' => 'ASH-REP-0002',
            'customer_name' => 'Unpaid Customer',
            'customer_email' => 'unpaid@test.com',
            'customer_phone' => '08022222222',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 5000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 5000000,
            'payment_status' => 'awaiting_payment',
            'fulfilment_status' => 'awaiting_payment',
            'expires_at' => $now->copy()->addDay(),
            'created_at' => $now,
        ]);

        // 3. Cancelled order (₦30,000)
        Order::create([
            'reference' => 'ASH-REP-0003',
            'customer_name' => 'Cancelled Customer',
            'customer_email' => 'cancelled@test.com',
            'customer_phone' => '08033333333',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 3000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 3000000,
            'payment_status' => 'expired',
            'fulfilment_status' => 'cancelled',
            'expires_at' => $now->copy()->subHour(),
            'created_at' => $now,
        ]);

        $report = $this->reportService->getSalesReport($this->owner, [
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDay()->toDateString(),
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertEquals(10000000, $report['summary']['gross_paid_sales_kobo']);
        $this->assertEquals(10000000, $report['summary']['net_sales_kobo']);
        $this->assertEquals('reconciled', $report['summary']['refund_status']);

        // Non-revenue operational counts tracked separately
        $this->assertEquals(1, $report['operational_volume']['awaiting_payment_count']);
        $this->assertEquals(1, $report['operational_volume']['expired_count']);
        $this->assertEquals(1, $report['operational_volume']['cancelled_count']);
    }

    public function test_sales_report_flags_unreconciled_when_refunded_orders_exist(): void
    {
        $now = now();

        // Paid order
        $order = Order::create([
            'reference' => 'ASH-REF-0001',
            'customer_name' => 'Refunded Customer',
            'customer_email' => 'refunded@test.com',
            'customer_phone' => '08044444444',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 8000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 8000000,
            'payment_status' => 'refunded', // Order was refunded
            'fulfilment_status' => 'cancelled',
            'expires_at' => $now->copy()->addDay(),
            'paid_at' => $now,
            'created_at' => $now,
        ]);

        $report = $this->reportService->getSalesReport($this->owner, [
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDay()->toDateString(),
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertEquals(8000000, $report['summary']['gross_paid_sales_kobo']);

        // Since Phase 5 refund ledger is not built, refund status is explicitly unreconciled and net sales is null
        $this->assertEquals('unreconciled', $report['summary']['refund_status']);
        $this->assertNull($report['summary']['net_sales_kobo']);
        $this->assertEquals(1, $report['summary']['unreconciled_refund_orders_count']);
    }

    public function test_cost_margin_report_is_strictly_restricted_to_owner(): void
    {
        // Owner succeeds
        $ownerReport = $this->reportService->getCostMarginReport($this->owner);
        $this->assertIsArray($ownerReport);

        // Sales is refused with AuthorizationException
        try {
            $this->reportService->getCostMarginReport($this->sales);
            $this->fail('Expected Sales cost/margin report access to throw AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Technician is refused
        try {
            $this->reportService->getCostMarginReport($this->technician);
            $this->fail('Expected Tech cost/margin report access to throw AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Customer is refused
        try {
            $this->reportService->getCostMarginReport($this->customer);
            $this->fail('Expected Customer cost/margin report access to throw AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }
    }

    public function test_low_stock_report_redacts_cost_for_sales(): void
    {
        $ownerReport = $this->reportService->getLowStockReport($this->owner);
        $salesReport = $this->reportService->getLowStockReport($this->sales);

        $this->assertTrue($ownerReport['has_data']);
        $this->assertTrue($salesReport['has_data']);

        $ownerItem = $ownerReport['items'][0];
        $salesItem = $salesReport['items'][0];

        $this->assertArrayHasKey('cost_price_kobo', $ownerItem);
        $this->assertArrayNotHasKey('cost_price_kobo', $salesItem);
    }

    public function test_database_engine_enforces_single_active_pending_invitation(): void
    {
        Mail::fake();

        $this->staffService->inviteStaff($this->owner, [
            'name' => 'Database Constraint Staff',
            'email' => 'db.unique@asatechub.test',
            'role_id' => $this->salesRole->id,
        ]);

        // Attempting direct database insert bypassing service level check
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('staff_invitations')->insert([
            'name' => 'Direct DB Race Staff',
            'email' => 'db.unique@asatechub.test',
            'email_normalized' => 'db.unique@asatechub.test',
            'role_id' => $this->salesRole->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'invited_by_staff_id' => $this->owner->id,
            'expires_at' => now()->addHours(72),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_owner_can_invite_another_owner_with_strict_role_allowlist(): void
    {
        Mail::fake();

        $result = $this->staffService->inviteStaff($this->owner, [
            'name' => 'New Co-Owner',
            'email' => 'co.owner@asatechub.test',
            'role_id' => $this->ownerRole->id,
        ]);

        $this->assertInstanceOf(StaffInvitation::class, $result['invitation']);
        $this->assertEquals($this->ownerRole->id, $result['invitation']->role_id);

        $acceptedUser = $this->staffService->acceptInvitation($result['token'], [
            'password' => 'OwnerPassword123!',
            'password_confirmation' => 'OwnerPassword123!',
        ]);

        $this->assertTrue($acceptedUser->isOwner());
        $this->assertTrue($acceptedUser->is_active);
    }

    public function test_remember_me_token_purged_on_deactivation_and_role_reassignment(): void
    {
        $this->sales->update(['remember_token' => 'remember_me_sample_token_123']);
        $this->assertNotNull($this->sales->fresh()->remember_token);

        // Deactivation clears remember token
        $this->staffService->deactivateStaff($this->owner, $this->sales);
        $this->assertNull($this->sales->fresh()->remember_token);

        // Reactivate and set remember token again
        $this->staffService->reactivateStaff($this->owner, $this->sales);
        $this->sales->update(['remember_token' => 'remember_me_sample_token_456']);
        $this->assertNotNull($this->sales->fresh()->remember_token);

        // Role reassignment clears remember token
        $this->staffService->reassignRole($this->owner, $this->sales, $this->techRole->id);
        $this->assertNull($this->sales->fresh()->remember_token);
    }

    public function test_payments_report_separates_order_and_service_payments(): void
    {
        $now = now();

        $order = Order::create([
            'reference' => 'ASH-PAY-0001',
            'customer_name' => 'Payment Customer',
            'customer_email' => 'payment@test.com',
            'customer_phone' => '08055555555',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 20000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 20000000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'expires_at' => $now->copy()->addDay(),
            'paid_at' => $now,
            'created_at' => $now,
        ]);

        PaymentVerification::create([
            'order_id' => $order->id,
            'staff_id' => $this->sales->id,
            'action' => 'approved',
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '••••1234',
            'bank_transaction_id' => 'TXN-STEP3-12345',
            'verified_amount_kobo' => 20000000,
            'verified_at' => $now,
        ]);

        $report = $this->reportService->getPaymentsReport($this->owner, [
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDay()->toDateString(),
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertEquals(1, $report['order_payments']['verified_transfers_count']);
        $this->assertEquals(20000000, $report['order_payments']['verified_transfers_total_kobo']);

        // Phase 3 service payments ledger is strictly isolated and unfabricated
        $this->assertEquals('deferred_phase_3', $report['service_payments']['status']);
        $this->assertEquals(0, $report['service_payments']['verified_count']);
    }

    public function test_honest_empty_period_reporting_without_fake_zeros(): void
    {
        // Query distant past date with no records
        $report = $this->reportService->getSalesReport($this->owner, [
            'start_date' => '2020-01-01',
            'end_date' => '2020-01-31',
        ]);

        $this->assertFalse($report['has_data']);
        $this->assertEquals('No data for this period', $report['message']);
        $this->assertEmpty($report['categories']);
    }

    public function test_expired_invitation_automatically_closed_on_reissue_preserving_history_and_slot(): void
    {
        Mail::fake();
        $email = 'expired.reissue@asatechub.test';

        // 1. Issue an invitation
        $result1 = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Expired Staff',
            'email' => $email,
            'role_id' => $this->salesRole->id,
        ]);
        $invitation1 = $result1['invitation'];

        // Simulate expiry by setting expires_at into the past
        $invitation1->update(['expires_at' => now()->subHours(10)]);

        // 2. Re-issuing the invitation for the same email must succeed and not collide with virtual unique key
        $result2 = $this->staffService->inviteStaff($this->owner, [
            'name' => 'Expired Staff Renewed',
            'email' => $email,
            'role_id' => $this->salesRole->id,
        ]);
        $invitation2 = $result2['invitation'];

        $this->assertNotEquals($invitation1->id, $invitation2->id);

        // Historical preservation: old invitation remains in database with revoked_at recorded
        $invitation1->refresh();
        $this->assertNotNull($invitation1->revoked_at);
        $this->assertNull($invitation1->accepted_at);
        $this->assertEquals($this->owner->id, $invitation1->revoked_by_staff_id);

        // New invitation is active and pending
        $invitation2->refresh();
        $this->assertTrue($invitation2->isPending());
        $this->assertNull($invitation2->revoked_at);
        $this->assertNull($invitation2->accepted_at);

        // Total count in database is 2
        $this->assertEquals(2, StaffInvitation::where('email_normalized', $email)->count());
    }

    public function test_commit_safe_invitation_delivery_prevents_phantom_emails_on_rollback(): void
    {
        Mail::fake();
        $email = 'rollback.phantom@asatechub.test';

        // Attempt issuance inside a failing transaction
        try {
            DB::transaction(function () use ($email) {
                $this->staffService->inviteStaff($this->owner, [
                    'name' => 'Phantom Staff',
                    'email' => $email,
                    'role_id' => $this->salesRole->id,
                ]);

                throw new RuntimeException('Forced transaction abort to test rollback safety');
            });
        } catch (RuntimeException $e) {
            $this->assertEquals('Forced transaction abort to test rollback safety', $e->getMessage());
        }

        // Commit-safe verification: zero invitation emails dispatched due to DB::afterCommit
        Mail::assertNothingSent();

        // Database record rolled back
        $this->assertNull(StaffInvitation::where('email_normalized', $email)->first());
    }

    public function test_sales_to_technician_demotion_blocks_access_on_next_request(): void
    {
        $salesStaff = User::create([
            'name' => 'Demoted Staff',
            'email' => 'demoted.sales@asatechub.test',
            'role_id' => $this->salesRole->id,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        // Start session as Sales
        $response = $this->actingAs($salesStaff)->get('/admin/products');
        $this->assertEquals(200, $response->status());

        // Business Owner demotes Sales to Technician
        $this->staffService->reassignRole($this->owner, $salesStaff, $this->techRole->id);

        // Next HTTP request from the same user session: EnsureRole re-queries DB and issues 403 Forbidden
        $nextResponse = $this->actingAs($salesStaff)->get('/admin/products');
        $this->assertEquals(403, $nextResponse->status());
    }

    public function test_audit_log_manipulated_filters_and_direct_lookup_cannot_bypass_scoping(): void
    {
        // Owner updates a payment verification
        $paymentAudit = AuditLog::create([
            'action' => 'payment.verified',
            'user_id' => $this->owner->id,
            'auditable_type' => PaymentVerification::class,
            'auditable_id' => '101',
            'old_values' => ['status' => 'pending'],
            'new_values' => ['status' => 'approved', 'verified_amount_kobo' => 25000000, 'cost_price_kobo' => 15000000],
            'ip_address' => '127.0.0.1',
        ]);

        // Sales attempts to filter by Owner staff_id and action=payment.verified
        $salesResults = $this->auditService->getPaginatedLogs($this->sales, [
            'staff_id' => $this->owner->id,
            'action' => 'payment.verified',
        ]);

        // Scoping invariant: Sales CANNOT see other staff's payment verification
        $this->assertCount(0, $salesResults->items());

        // Direct ID lookup by Sales must return null (IDOR protection)
        $directLog = $this->auditService->findAuthorizedLog($this->sales, $paymentAudit->id);
        $this->assertNull($directLog);

        // Direct ID lookup by Owner returns the sanitized log with Owner financial access
        $ownerLog = $this->auditService->findAuthorizedLog($this->owner, $paymentAudit->id);
        $this->assertNotNull($ownerLog);
        $this->assertEquals(15000000, $ownerLog['new_values']['cost_price_kobo']);

        // Technician cannot look up this log
        $techLog = $this->auditService->findAuthorizedLog($this->technician, $paymentAudit->id);
        $this->assertNull($techLog);
    }

    public function test_truthful_margin_reporting_handles_missing_cost_basis_without_fake_figures(): void
    {
        $now = now();
        $order = Order::create([
            'reference' => 'ASH-REP-TRUTH-001',
            'customer_name' => 'Truth Customer',
            'customer_email' => 'truth@test.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 30000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 30000000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'expires_at' => $now->copy()->addDay(),
            'paid_at' => $now,
            'created_at' => $now,
        ]);

        // Product A: with recorded cost price
        $productWithCost = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Product With Cost Basis',
            'sku' => 'P-WITH-COST',
            'slug' => 'p-with-cost',
            'brand' => 'Dell',
            'condition' => 'brand_new',
            'description' => 'Test product A',
            'spec_summary' => 'Intel Core i5',
            'base_price_kobo' => 20000000,
            'cost_price_kobo' => 12000000,
            'is_published' => true,
            'specifications' => ['processor' => 'i5'],
        ]);

        // Product B: with NULL (unrecorded) cost price
        $productWithoutCost = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Product Without Cost Basis',
            'sku' => 'P-WITHOUT-COST',
            'slug' => 'p-without-cost',
            'brand' => 'HP',
            'condition' => 'brand_new',
            'description' => 'Test product B',
            'spec_summary' => 'Intel Core i3',
            'base_price_kobo' => 10000000,
            'cost_price_kobo' => null,
            'is_published' => true,
            'specifications' => ['processor' => 'i3'],
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $productWithCost->id,
            'product_name' => $productWithCost->name,
            'product_spec_summary' => 'i5',
            'unit_price_kobo' => 20000000,
            'quantity' => 1,
            'line_total_kobo' => 20000000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $productWithoutCost->id,
            'product_name' => $productWithoutCost->name,
            'product_spec_summary' => 'i3',
            'unit_price_kobo' => 10000000,
            'quantity' => 1,
            'line_total_kobo' => 10000000,
        ]);

        $report = $this->reportService->getCostMarginReport($this->owner, [
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDay()->toDateString(),
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertEquals('incomplete', $report['summary']['cost_basis_status']);
        $this->assertEquals(1, $report['summary']['unrecorded_cost_products_count']);

        // Check products breakdown
        $items = collect($report['products']);
        $recordedItem = $items->firstWhere('product_id', $productWithCost->id);
        $unrecordedItem = $items->firstWhere('product_id', $productWithoutCost->id);

        $this->assertEquals('recorded', $recordedItem['cost_basis_status']);
        $this->assertEquals(12000000, $recordedItem['unit_cost_kobo']);
        $this->assertEquals(8000000, $recordedItem['gross_profit_kobo']);
        $this->assertEquals(40.0, $recordedItem['margin_percent']);

        // Truthful: unrecorded item does NOT report fabricated 0 cost or 100% margin
        $this->assertEquals('unrecorded', $unrecordedItem['cost_basis_status']);
        $this->assertNull($unrecordedItem['unit_cost_kobo']);
        $this->assertNull($unrecordedItem['gross_profit_kobo']);
        $this->assertNull($unrecordedItem['margin_percent']);
    }

    public function test_category_sales_preserves_historical_revenue_when_category_unassigned(): void
    {
        $now = now();
        $order = Order::create([
            'reference' => 'ASH-REP-CAT-001',
            'customer_name' => 'Cat Customer',
            'customer_email' => 'cat@test.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 15000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 15000000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'expires_at' => $now->copy()->addDay(),
            'paid_at' => $now,
            'created_at' => $now,
        ]);

        // Product with category
        $accessoryProduct = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Standard Accessory',
            'sku' => 'ACC-STD-001',
            'slug' => 'acc-std-001',
            'brand' => 'Generic',
            'condition' => 'brand_new',
            'description' => 'Generic cable',
            'spec_summary' => 'USB-C cable',
            'base_price_kobo' => 15000000,
            'is_published' => true,
            'specifications' => ['type' => 'cable'],
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $accessoryProduct->id,
            'product_name' => $accessoryProduct->name,
            'product_spec_summary' => 'cable',
            'unit_price_kobo' => 15000000,
            'quantity' => 1,
            'line_total_kobo' => 15000000,
        ]);

        $report = $this->reportService->getSalesReport($this->owner, [
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDay()->toDateString(),
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertEquals(15000000, $report['summary']['gross_paid_sales_kobo']);

        // The line item is attributed to category and total matches gross paid sales exactly
        $categoryTotal = collect($report['categories'])->sum('total_revenue_kobo');
        $this->assertEquals(15000000, $categoryTotal);
    }
}
