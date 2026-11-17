<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\ServicePaymentEvidence;
use App\Models\User;
use App\Services\Services\ServicePaymentEvidenceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServicePaymentEvidenceSubmissionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $customer;
    protected User $otherCustomer;
    protected User $technician;
    protected User $owner;
    protected ServicePaymentEvidenceService $evidenceService;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();
        $this->otherCustomer = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();

        $this->evidenceService = app(ServicePaymentEvidenceService::class);
    }

    public function test_customer_submits_valid_pdf_evidence_successfully(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-8001',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Evidence Customer',
            'customer_email' => 'evidence@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Inspiron',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Power failure',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $file = UploadedFile::fake()->create('bank_receipt.pdf', 1024, 'application/pdf');

        $evidence = $this->evidenceService->submitEvidence($job, $file, [
            'amount_declared_kobo' => 4500000,
            'transfer_reference' => 'NIP-EVID-001',
            'customer_notes' => 'Paid via mobile banking app',
        ], $this->customer);

        $this->assertSame(ServicePaymentEvidence::STATUS_PENDING, $evidence->review_status);
        $this->assertSame(4500000, $evidence->amount_declared_kobo);
        $this->assertSame('NIP-EVID-001', $evidence->transfer_reference);
        $this->assertTrue($evidence->is_latest);

        // Job operational status remains unchanged ('ready')
        $job->refresh();
        $this->assertSame(ServiceJob::STATUS_READY, $job->status);
        $this->assertSame(ServiceJob::EVIDENCE_SUBMITTED, $job->evidence_review_status);
        $this->assertSame(ServiceJob::SETTLEMENT_UNPAID, $job->financial_settlement_status);

        Storage::disk('private')->assertExists($evidence->file_path);
    }

    public function test_submitting_evidence_exceeding_5mb_throws_validation_exception(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-8002',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Large File Customer',
            'customer_email' => 'large@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'Pavilion',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen',
            'status' => ServiceJob::STATUS_READY,
        ]);

        // 6MB file
        $file = UploadedFile::fake()->create('large_receipt.jpg', 6 * 1024, 'image/jpeg');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('exceeds the 5MB size limit');

        $this->evidenceService->submitEvidence($job, $file, [
            'amount_declared_kobo' => 3000000,
        ], $this->customer);
    }

    public function test_submitting_disallowed_mime_type_is_rejected(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-8003',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Bad File Customer',
            'customer_email' => 'badfile@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Apple',
            'device_model' => 'MacBook Air',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Keyboard',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $file = UploadedFile::fake()->create('malicious.exe', 500, 'application/x-msdownload');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Only JPG, PNG, and PDF receipt documents are permitted');

        $this->evidenceService->submitEvidence($job, $file, [
            'amount_declared_kobo' => 5000000,
        ], $this->customer);
    }

    public function test_resubmission_marks_previous_evidence_not_latest(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-8004',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Resubmit Customer',
            'customer_email' => 'resubmit@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Lenovo',
            'device_model' => 'IdeaPad',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Hinges',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $file1 = UploadedFile::fake()->create('receipt_v1.jpg', 500, 'image/jpeg');
        $evidence1 = $this->evidenceService->submitEvidence($job, $file1, [
            'amount_declared_kobo' => 2000000,
            'transfer_reference' => 'TXN-1',
        ], $this->customer);

        $this->assertTrue($evidence1->is_latest);

        $file2 = UploadedFile::fake()->create('receipt_v2.jpg', 600, 'image/jpeg');
        $evidence2 = $this->evidenceService->submitEvidence($job, $file2, [
            'amount_declared_kobo' => 2000000,
            'transfer_reference' => 'TXN-2',
        ], $this->customer);

        $evidence1->refresh();
        $evidence2->refresh();

        $this->assertFalse($evidence1->is_latest);
        $this->assertTrue($evidence2->is_latest);
    }

    public function test_technician_is_forbidden_from_downloading_evidence(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-8005',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Tech Blocked',
            'customer_email' => 'techblocked@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Acer',
            'device_model' => 'Aspire',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Overheating',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $file = UploadedFile::fake()->create('secret_evidence.png', 400, 'image/png');
        $evidence = $this->evidenceService->submitEvidence($job, $file, [
            'amount_declared_kobo' => 1500000,
        ], $this->customer);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->expectExceptionMessage('Technicians are forbidden');

        $this->evidenceService->getEvidenceFileStream($job, $evidence, $this->technician);
    }

    public function test_authorized_owner_and_owning_customer_can_stream_evidence(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-8006',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Owner Stream',
            'customer_email' => 'ownerstream@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'G15',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Charging port',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $file = UploadedFile::fake()->create('customer_proof.jpg', 300, 'image/jpeg');
        $evidence = $this->evidenceService->submitEvidence($job, $file, [
            'amount_declared_kobo' => 3500000,
        ], $this->customer);

        // Owner streaming
        $responseOwner = $this->evidenceService->getEvidenceFileStream($job, $evidence, $this->owner);
        $this->assertSame(200, $responseOwner->getStatusCode());

        // Owning Customer streaming
        $responseCustomer = $this->evidenceService->getEvidenceFileStream($job, $evidence, $this->customer);
        $this->assertSame(200, $responseCustomer->getStatusCode());
    }
}
