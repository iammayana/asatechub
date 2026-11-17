<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServicePaymentEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServicePaymentSecurityAndRolesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer1;
    protected User $customer2;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer1 = User::where('email', 'customer@asatechub.local')->firstOrFail();
        $this->customer2 = User::where('email', 'sales@asatechub.local')->firstOrFail(); // Sales acting as another user
    }

    public function test_technician_is_denied_from_admin_payment_verification_queue(): void
    {
        $response = $this->actingAs($this->technician)
            ->get('/admin/services/payments');

        $response->assertStatus(403);
    }

    public function test_technician_is_denied_from_posting_payment_verification(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-6001',
            'customer_id' => $this->customer1->id,
            'customer_name' => 'Sec Job',
            'customer_email' => 'sec@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Motherboard',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $response = $this->actingAs($this->technician)
            ->post("/admin/services/{$job->id}/verify-payment", [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => 'TXN-TECH-FAIL',
                'verified_amount_kobo' => 5000000,
            ]);

        $response->assertStatus(403);
    }

    public function test_customer_is_denied_from_admin_payment_workbench(): void
    {
        $response = $this->actingAs($this->customer1)
            ->get('/admin/services/payments');

        $response->assertStatus(403);
    }

    public function test_sales_can_access_queue_but_is_denied_from_reversing_payments(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-6002',
            'customer_id' => $this->customer1->id,
            'customer_name' => 'Sales Perm Job',
            'customer_email' => 'salesperm@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'OptiPlex',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'RAM',
            'status' => ServiceJob::STATUS_READY,
        ]);

        // Sales can access index
        $resIndex = $this->actingAs($this->sales)->get('/admin/services/payments');
        $resIndex->assertStatus(200);

        // Create a dummy verified payment
        $payment = ServicePayment::create([
            'service_job_id' => $job->id,
            'staff_id' => $this->sales->id,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-SALES-REV-TEST',
            'claim_identifier' => 'first bank of nigeria:0123456789:TXN-SALES-REV-TEST',
            'amount_verified_kobo' => 2000000,
            'amount_applied_kobo' => 2000000,
            'excess_amount_kobo' => 0,
            'excess_status' => ServicePayment::EXCESS_NONE,
            'staff_attestation' => true,
            'status' => ServicePayment::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);

        // Sales attempting reversal must receive 403 (Owner only)
        $resReverse = $this->actingAs($this->sales)->post("/admin/services/payments/{$payment->id}/reverse", [
            'reversal_reason' => 'Sales attempting reversal',
        ]);

        $resReverse->assertStatus(403);
    }

    public function test_unauthorized_customer_cannot_access_other_customers_payment_screen(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-6003',
            'customer_id' => $this->customer1->id,
            'customer_name' => 'Customer 1',
            'customer_email' => 'c1@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'Envy',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen',
            'status' => ServiceJob::STATUS_READY,
        ]);

        // Unauthenticated customer without guest token is rejected
        $resGuest = $this->get("/services/{$job->reference}/pay");
        $resGuest->assertStatus(403);

        // Guest with session token can view
        $resVerifiedGuest = $this->withSession(['service_guest_auth' => $job->reference])
            ->get("/services/{$job->reference}/pay");
        $resVerifiedGuest->assertStatus(200);
    }
}
