<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\ServiceCollectionCode;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServiceReceipt;
use App\Models\User;
use App\Services\Services\ServiceCollectionCodeService;
use App\Services\Services\ServiceHandoverService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceHandoverFinancialRevalidationTest extends TestCase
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

    protected function createSettledJobWithReceipt(int $payableKobo = 4000000, int $paidKobo = 4000000, int $excessKobo = 0): array
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-9101',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Fatima Aliyu',
            'customer_email' => 'fatima@example.com',
            'customer_phone' => '08098765432',
            'category' => 'laptop',
            'device_brand' => 'HP',
            'device_model' => 'ProBook 450 G8',
            'service_type' => 'repair',
            'reported_fault' => 'Screen replacement',
            'status' => ServiceJob::STATUS_AWAITING_COLLECTION,
            'paid_amount_kobo' => $paidKobo,
            'financial_settlement_status' => $excessKobo > 0 ? ServiceJob::SETTLEMENT_FULLY_PAID_WITH_EXCESS : ServiceJob::SETTLEMENT_FULLY_PAID,
            'priority' => ServiceJob::PRIORITY_STANDARD,
        ]);

        $estimate = ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->sales->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'scope_summary' => 'Replace LCD screen',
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
            'bank_transaction_id' => 'TXN-FIN-' . uniqid(),
            'claim_identifier' => hash('sha256', 'FIN-' . uniqid()),
            'amount_verified_kobo' => $paidKobo + $excessKobo,
            'amount_applied_kobo' => $paidKobo,
            'excess_amount_kobo' => $excessKobo,
            'excess_reference' => $excessKobo > 0 ? 'EXC-2026-0001' : null,
            'excess_status' => $excessKobo > 0 ? ServicePayment::EXCESS_PENDING_OWNER_REVIEW : ServicePayment::EXCESS_NONE,
            'staff_attestation' => true,
            'status' => ServicePayment::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);

        $receipt = ServiceReceipt::create([
            'service_job_id' => $job->id,
            'service_payment_id' => $payment->id,
            'receipt_number' => 'RCP-2026-9001',
            'issued_by_id' => $this->sales->id,
            'customer_name' => $job->customer_name,
            'customer_phone' => $job->customer_phone,
            'customer_email' => $job->customer_email,
            'amount_paid_kobo' => $paidKobo + $excessKobo,
            'total_service_amount_kobo' => $paidKobo,
            'balance_remaining_kobo' => 0,
            'fitted_parts_snapshot' => [],
            'services_rendered_snapshot' => [],
            'payment_methods_summary' => ['method' => 'bank_transfer'],
            'excess_credit_note' => $excessKobo > 0 ? "Excess credit: ₦" . ($excessKobo / 100) : null,
            'status' => ServiceReceipt::STATUS_ISSUED,
            'issued_at' => now(),
        ]);

        $code = $this->codeService->generateForJob($job, $this->sales);

        return [$job, $payment, $receipt, $code];
    }

    public function test_handover_rejection_when_repair_liability_is_unpaid_or_partially_paid(): void
    {
        [$job, $payment, $receipt, $code] = $this->createSettledJobWithReceipt();

        // Mutate job to partially paid
        $job->update([
            'financial_settlement_status' => ServiceJob::SETTLEMENT_PARTIALLY_PAID,
            'paid_amount_kobo' => 2000000,
        ]);
        $payment->update(['amount_applied_kobo' => 2000000]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Repair liability is not fully settled');

        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $code->decryptCode(),
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);
    }

    public function test_handover_rejection_when_official_receipt_is_voided_or_missing(): void
    {
        [$job, $payment, $receipt, $code] = $this->createSettledJobWithReceipt();

        // Void the receipt
        $receipt->void($this->owner, 'Testing missing receipt rejection');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('No active, unvoided official receipt');

        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $code->decryptCode(),
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);
    }

    public function test_handover_succeeds_when_customer_has_excess_refundable_credit(): void
    {
        // ₦50,000 estimate, ₦50,000 applied, ₦10,000 excess credit (Overpaid ₦60,000)
        [$job, $payment, $receipt, $code] = $this->createSettledJobWithReceipt(5000000, 5000000, 1000000);

        $this->assertSame(ServiceJob::SETTLEMENT_FULLY_PAID_WITH_EXCESS, $job->financial_settlement_status);
        $this->assertSame(1000000, $job->totalExcessLiabilityKobo());
        $this->assertSame(0, $job->outstandingBalanceKobo());
        $this->assertTrue($job->isFullyPaid());

        $handover = $this->handoverService->executeHandover($job->id, [
            'collection_code' => $code->decryptCode(),
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);

        $this->assertNotNull($handover);
        $this->assertSame($job->id, $handover->service_job_id);
        $this->assertSame(ServiceJob::STATUS_COMPLETED, $job->fresh()->status);
        // Excess credit remains safely preserved
        $this->assertSame(1000000, $job->fresh()->totalExcessLiabilityKobo());
    }

    public function test_handover_rejection_when_administrative_collection_hold_is_active(): void
    {
        [$job, $payment, $receipt, $code] = $this->createSettledJobWithReceipt();

        $this->handoverService->toggleHold($job, true, 'Customer reported missing power cord', $this->sales);

        $this->assertTrue($job->fresh()->has_collection_hold);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('active administrative hold');

        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $code->decryptCode(),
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
