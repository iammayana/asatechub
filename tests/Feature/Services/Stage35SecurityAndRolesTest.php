<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\ServiceCollectionCode;
use App\Models\ServiceEstimate;
use App\Models\ServiceHandover;
use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServiceReceipt;
use App\Models\ServiceWarranty;
use App\Models\User;
use App\Services\Services\ServiceCollectionCodeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Stage35SecurityAndRolesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected User $otherCustomer;
    protected ServiceCollectionCodeService $codeService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        // Create or get other customer
        $this->otherCustomer = User::firstOrCreate(
            ['email' => 'other_customer@example.com'],
            [
                'name' => 'Other Customer',
                'phone' => '08099998888',
                'password' => bcrypt('Password123!'),
                'role_id' => null,
            ]
        );

        $this->codeService = app(ServiceCollectionCodeService::class);
    }

    protected function createReadyJob(int $payableKobo = 5000000): array
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-SEC-' . rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Suleiman Danladi',
            'customer_email' => 'suleiman@example.com',
            'customer_phone' => '08022223333',
            'category' => 'laptop',
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 5420',
            'serial_number' => 'DL' . rand(100000, 999999),
            'service_type' => 'repair',
            'reported_fault' => 'Battery replacement',
            'accessories_included' => 'Original 65W AC Adapter',
            'status' => ServiceJob::STATUS_AWAITING_COLLECTION,
            'paid_amount_kobo' => $payableKobo,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_FULLY_PAID,
            'priority' => ServiceJob::PRIORITY_STANDARD,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->sales->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'scope_summary' => 'Dell 4-cell 68Whr battery replacement',
            'parts_total_kobo' => $payableKobo,
            'labor_fee_kobo' => 0,
            'total_payable_kobo' => $payableKobo,
            'approved_at' => now(),
        ]);

        $payment = ServicePayment::create([
            'service_job_id' => $job->id,
            'staff_id' => $this->sales->id,
            'receiving_bank_name' => 'First Bank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-SEC-' . rand(100000, 999999),
            'claim_identifier' => hash('sha256', 'SEC-' . uniqid()),
            'amount_verified_kobo' => $payableKobo,
            'amount_applied_kobo' => $payableKobo,
            'excess_amount_kobo' => 0,
            'excess_status' => ServicePayment::EXCESS_NONE,
            'staff_attestation' => true,
            'status' => ServicePayment::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);

        ServiceReceipt::create([
            'service_job_id' => $job->id,
            'service_payment_id' => $payment->id,
            'receipt_number' => 'RCP-2026-SEC-' . rand(1000, 9999),
            'issued_by_id' => $this->sales->id,
            'customer_name' => $job->customer_name,
            'customer_phone' => $job->customer_phone,
            'customer_email' => $job->customer_email,
            'amount_paid_kobo' => $payableKobo,
            'total_service_amount_kobo' => $payableKobo,
            'balance_remaining_kobo' => 0,
            'fitted_parts_snapshot' => [],
            'services_rendered_snapshot' => [],
            'payment_methods_summary' => ['method' => 'bank_transfer'],
            'status' => ServiceReceipt::STATUS_ISSUED,
            'issued_at' => now(),
        ]);

        $code = $this->codeService->generateForJob($job, $this->sales);

        return [$job, $code];
    }

    public function test_owner_and_sales_can_access_handover_counter(): void
    {
        [$job] = $this->createReadyJob();

        $this->actingAs($this->owner)
            ->get(route('admin.services.handover.show', $job->reference))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('Admin/Services/Handover'));

        $this->actingAs($this->sales)
            ->get(route('admin.services.handover.show', $job->reference))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('Admin/Services/Handover'));
    }

    public function test_technician_is_forbidden_from_handover_counter(): void
    {
        [$job] = $this->createReadyJob();

        $this->actingAs($this->technician)
            ->get(route('admin.services.handover.show', $job->reference))
            ->assertStatus(403);
    }

    public function test_technician_is_forbidden_from_code_verification_and_handover_execution(): void
    {
        [$job, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        // 1. Verify code API
        $this->actingAs($this->technician)
            ->postJson(route('admin.services.handover.verify-code', $job->reference), [
                'code' => $plainCode,
            ])
            ->assertStatus(403);

        // 2. Execute handover API
        $this->actingAs($this->technician)
            ->postJson(route('admin.services.handover.execute', $job->reference), [
                'collection_code' => $plainCode,
                'collector_type' => 'customer',
                'collector_name' => $job->customer_name,
                'collector_phone' => $job->customer_phone,
                'condition_verified' => true,
                'accessories_reconciled' => true,
                'power_on_tested' => true,
                'customer_acknowledged' => true,
            ])
            ->assertStatus(403);
    }

    public function test_sales_is_forbidden_from_lost_code_override(): void
    {
        [$job] = $this->createReadyJob();

        $this->actingAs($this->sales)
            ->postJson(route('admin.services.handover.override', $job->reference), [
                'override_reason' => 'Customer claims they lost their code and phone died.',
                'collector_type' => 'customer',
                'collector_name' => $job->customer_name,
                'collector_phone' => $job->customer_phone,
                'id_type_inspected' => 'national_id',
                'condition_verified' => true,
                'accessories_reconciled' => true,
                'power_on_tested' => true,
                'customer_acknowledged' => true,
            ])
            ->assertStatus(403);
    }

    public function test_owner_can_execute_lost_code_override(): void
    {
        [$job] = $this->createReadyJob();

        $response = $this->actingAs($this->owner)
            ->post(route('admin.services.handover.override', $job->reference), [
                'override_reason' => 'Verified customer driver license and physical device serial number.',
                'collector_type' => 'customer',
                'collector_name' => $job->customer_name,
                'collector_phone' => $job->customer_phone,
                'id_type_inspected' => 'drivers_license',
                'condition_verified' => true,
                'accessories_reconciled' => true,
                'power_on_tested' => true,
                'customer_acknowledged' => true,
                'handover_notes' => 'Owner authorized emergency release.',
            ]);

        $response->assertRedirect(route('admin.services.handover.show', $job->reference));
        $response->assertSessionHas('success');

        $job->refresh();
        $this->assertSame(ServiceJob::STATUS_COMPLETED, $job->status);
    }

    public function test_technician_is_forbidden_from_toggling_collection_hold(): void
    {
        [$job] = $this->createReadyJob();

        $this->actingAs($this->technician)
            ->postJson(route('admin.services.handover.toggle-hold', $job->reference), [
                'hold_reason' => 'Suspected hardware issue',
            ])
            ->assertStatus(403);
    }

    public function test_public_guest_tracking_does_not_disclose_collection_code(): void
    {
        [$job, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        // 1. Guest unverified access redirects to tracking lookup
        $this->get(route('services.show', $job->reference))
            ->assertRedirect(route('services.track', ['ref' => $job->reference]));

        // 2. Guest lookup screen does not reveal verifiedJob
        $lookupResponse = $this->get(route('services.track', ['ref' => $job->reference]));
        $lookupResponse->assertStatus(200);
        $this->assertNull($lookupResponse->viewData('page')['props']['verifiedJob']);
        $lookupResponse->assertDontSee($plainCode);

        // 3. Guest with verified session (Reference + Phone/Email match)
        $verifiedGuestResponse = $this->withSession(["service_verified_{$job->reference}" => true])
            ->get(route('services.show', $job->reference));

        $verifiedGuestResponse->assertStatus(200);
        $verifiedProps = $verifiedGuestResponse->viewData('page')['props']['verifiedJob'];

        $this->assertNotNull($verifiedProps);
        $this->assertFalse($verifiedProps['is_customer_owner']);
        $this->assertNull($verifiedProps['collection_code'], 'Collection code must be null for guest session.');
        $this->assertNotNull($verifiedProps['customer_email_masked']);
        $verifiedGuestResponse->assertDontSee($plainCode);
    }

    public function test_authenticated_customer_owner_can_view_collection_code(): void
    {
        [$job, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        // Customer who owns this job
        $response = $this->actingAs($this->customer)
            ->get(route('services.show', $job->reference));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/Track')
            ->where('verifiedJob.is_customer_owner', true)
            ->where('verifiedJob.collection_code', $plainCode)
        );
    }

    public function test_unauthenticated_or_wrong_customer_cannot_view_warranty_certificate(): void
    {
        [$job] = $this->createReadyJob();

        // Unauthenticated access redirects to tracking page with notice
        $guestResponse = $this->get(route('services.warranty', $job->reference));
        $guestResponse->assertRedirect(route('services.track', ['ref' => $job->reference]));

        // Another customer (not the owner) redirects as well
        $wrongCustomerResponse = $this->actingAs($this->otherCustomer)
            ->get(route('services.warranty', $job->reference));
        $wrongCustomerResponse->assertRedirect(route('services.track', ['ref' => $job->reference]));
    }

    public function test_unauthenticated_requests_to_admin_handover_routes_redirect_to_login(): void
    {
        [$job] = $this->createReadyJob();

        $this->get(route('admin.services.handover.show', $job->reference))
            ->assertRedirect(route('login'));

        $this->postJson(route('admin.services.handover.verify-code', $job->reference), ['code' => 'ABC234'])
            ->assertStatus(401);
    }
}
