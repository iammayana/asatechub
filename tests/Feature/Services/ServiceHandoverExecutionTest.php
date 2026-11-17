<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\ServiceCollectionCode;
use App\Models\ServiceEstimate;
use App\Models\ServiceHandover;
use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServiceReceipt;
use App\Models\ServiceWarranty;
use App\Models\User;
use App\Services\Services\ServiceCollectionCodeService;
use App\Services\Services\ServiceHandoverService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceHandoverExecutionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected ServiceHandoverService $handoverService;
    protected ServiceCollectionCodeService $codeService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->handoverService = app(ServiceHandoverService::class);
        $this->codeService = app(ServiceCollectionCodeService::class);
    }

    protected function createReadyJob(int $payableKobo = 4500000): array
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-9201',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Usman Garba',
            'customer_email' => 'usman@example.com',
            'customer_phone' => '08023456789',
            'category' => 'laptop',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T14',
            'serial_number' => 'PC123456',
            'service_type' => 'repair',
            'reported_fault' => 'Keyboard replacement',
            'accessories_included' => 'Original 65W USB-C Charger',
            'status' => ServiceJob::STATUS_AWAITING_COLLECTION,
            'paid_amount_kobo' => $payableKobo,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_FULLY_PAID,
            'priority' => ServiceJob::PRIORITY_STANDARD,
        ]);

        $estimate = ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->sales->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'scope_summary' => 'Replace ThinkPad backlit keyboard',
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
            'bank_transaction_id' => 'TXN-EXEC-' . uniqid(),
            'claim_identifier' => hash('sha256', 'EXEC-' . uniqid()),
            'amount_verified_kobo' => $payableKobo,
            'amount_applied_kobo' => $payableKobo,
            'excess_amount_kobo' => 0,
            'excess_status' => ServicePayment::EXCESS_NONE,
            'staff_attestation' => true,
            'status' => ServicePayment::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);

        $receipt = ServiceReceipt::create([
            'service_job_id' => $job->id,
            'service_payment_id' => $payment->id,
            'receipt_number' => 'RCP-2026-9201',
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

        return [$job, $payment, $receipt, $code];
    }

    public function test_customer_handover_execution_consumes_code_activates_warranty_and_seals_job(): void
    {
        [$job, $payment, $receipt, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        $handover = $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Customer collected laptop personally at main counter.',
        ], $this->sales);

        $this->assertNotNull($handover);
        $this->assertSame($job->id, $handover->service_job_id);
        $this->assertSame($this->sales->id, $handover->released_by_id);
        $this->assertSame('customer', $handover->collector_type);
        $this->assertSame($job->customer_name, $handover->collector_name);
        $this->assertTrue($handover->customer_acknowledged);

        // Code must be CONSUMED atomically
        $freshCode = $code->fresh();
        $this->assertSame(ServiceCollectionCode::STATUS_CONSUMED, $freshCode->status);
        $this->assertNotNull($freshCode->consumed_at);
        $this->assertSame($this->sales->id, $freshCode->consumed_by_id);

        // Job must be transitioned to COMPLETED
        $freshJob = $job->fresh();
        $this->assertSame(ServiceJob::STATUS_COMPLETED, $freshJob->status);

        // Warranty must be activated atomically
        $warranty = ServiceWarranty::where('service_job_id', $job->id)->first();
        $this->assertNotNull($warranty);
        $this->assertSame($handover->id, $warranty->service_handover_id);
        $this->assertSame(ServiceWarranty::STATUS_ACTIVE, $warranty->status);
        $this->assertStringStartsWith('WAR-', $warranty->warranty_reference);
        $this->assertSame(30, $warranty->duration_days);
    }

    public function test_representative_collection_with_id_inspection_records_identity_without_id_numbers(): void
    {
        [$job, $payment, $receipt, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        $handover = $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'representative',
            'collector_name' => 'Bala Usman',
            'collector_phone' => '08091122334',
            'representative_relationship' => 'Brother',
            'id_type_inspected' => 'national_id',
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Brother picked up with customer authorization and shared code.',
        ], $this->sales);

        $this->assertNotNull($handover);
        $this->assertSame('representative', $handover->collector_type);
        $this->assertSame('Bala Usman', $handover->collector_name);
        $this->assertSame('08091122334', $handover->collector_phone);
        $this->assertSame('Brother', $handover->representative_relationship);
        $this->assertSame('national_id', $handover->id_type_inspected);

        // Ensure database schema does not have id_number field
        $this->assertFalse(array_key_exists('id_number', $handover->getAttributes()));
        $this->assertFalse(array_key_exists('government_id_number', $handover->getAttributes()));
    }

    public function test_representative_collection_fails_if_relationship_or_id_type_is_missing(): void
    {
        [$job, $payment, $receipt, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        $this->expectException(ValidationException::class);

        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'representative',
            'collector_name' => 'Bala Usman',
            'collector_phone' => '08091122334',
            // Missing representative_relationship and id_type_inspected
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);
    }

    public function test_owner_only_lost_code_override_handover_succeeds(): void
    {
        [$job, $payment, $receipt, $code] = $this->createReadyJob();

        $handover = $this->handoverService->executeHandover($job->id, [
            'is_owner_override' => true,
            'override_reason' => 'Customer smartphone broke down, cannot access email. Verified customer via Driver License.',
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'id_type_inspected' => 'drivers_license',
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->owner);

        $this->assertNotNull($handover);
        $this->assertTrue($handover->is_owner_override);
        $this->assertSame($this->owner->id, $handover->override_by_id);
        $this->assertSame(ServiceJob::STATUS_COMPLETED, $job->fresh()->status);
    }

    public function test_sales_role_attempting_lost_code_override_is_forbidden(): void
    {
        [$job, $payment, $receipt, $code] = $this->createReadyJob();

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Only an Owner can authorize a lost-code handover override');

        $this->handoverService->executeHandover($job->id, [
            'is_owner_override' => true,
            'override_reason' => 'Sales staff attempting override',
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'id_type_inspected' => 'national_id',
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);
    }

    public function test_completed_job_cannot_be_handed_over_again(): void
    {
        [$job, $payment, $receipt, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        // 1st Handover: Succeeds
        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);

        $this->assertSame(ServiceJob::STATUS_COMPLETED, $job->fresh()->status);

        // 2nd Handover attempt: Must be rejected
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Device is not ready for handover. Current status: completed.');

        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);
    }
}
