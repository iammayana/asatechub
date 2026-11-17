<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\ServiceJob;
use App\Models\ServicePaymentEvent;
use App\Models\ServicePaymentEvidence;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServicePaymentEvidenceService
{
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'application/pdf',
    ];

    private const MAX_SIZE_BYTES = 5 * 1024 * 1024; // 5MB

    /**
     * Customer or verified guest uploads proof of bank transfer.
     *
     * @param ServiceJob $job
     * @param UploadedFile $file
     * @param array{
     *     amount_declared_kobo: int,
     *     transfer_reference?: string|null,
     *     customer_notes?: string|null
     * } $data
     * @param User|null $customer
     * @return ServicePaymentEvidence
     * @throws ValidationException
     */
    public function submitEvidence(ServiceJob $job, UploadedFile $file, array $data, ?User $customer = null): ServicePaymentEvidence
    {
        // 1. Strict Content and Extension Validation
        $mime = $file->getMimeType();
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'receipt_file' => ['Only JPG, PNG, and PDF receipt documents are permitted.']
            ]);
        }

        if ($file->getSize() > self::MAX_SIZE_BYTES) {
            throw ValidationException::withMessages([
                'receipt_file' => ['The uploaded receipt exceeds the 5MB size limit.']
            ]);
        }

        // 2. Private Storage Storage Execution (Never publicly accessible)
        $path = $file->store('service_payment_evidence/' . date('Y/m'), 'private');
        if (!$path) {
            throw ValidationException::withMessages([
                'receipt_file' => ['Failed to securely store payment evidence. Please try again.']
            ]);
        }

        return DB::transaction(function () use ($job, $file, $path, $mime, $data, $customer) {
            $lockedJob = ServiceJob::where('id', $job->id)->lockForUpdate()->firstOrFail();

            // Set previous evidence for this job to is_latest = false
            ServicePaymentEvidence::where('service_job_id', $lockedJob->id)
                ->where('is_latest', true)
                ->update(['is_latest' => false]);

            $evidence = ServicePaymentEvidence::create([
                'service_job_id' => $lockedJob->id,
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_size_bytes' => $file->getSize(),
                'mime_type' => $mime,
                'transfer_reference' => $data['transfer_reference'] ?? null,
                'amount_declared_kobo' => (int) $data['amount_declared_kobo'],
                'customer_notes' => $data['customer_notes'] ?? null,
                'review_status' => ServicePaymentEvidence::STATUS_PENDING,
                'is_latest' => true,
            ]);

            // Operational Invariant: Job operational status remains UNCHANGED (e.g. 'ready')
            // Only evidence_review_status is updated to 'submitted'
            $lockedJob->evidence_review_status = ServiceJob::EVIDENCE_SUBMITTED;
            $lockedJob->save();

            // Record Financial Audit Event
            ServicePaymentEvent::record(
                serviceJobId: $lockedJob->id,
                eventType: ServicePaymentEvent::TYPE_EVIDENCE_SUBMITTED,
                actorId: $customer?->id,
                actorRole: $customer ? 'customer' : 'guest',
                details: [
                    'evidence_id' => $evidence->id,
                    'file_name' => $file->getClientOriginalName(),
                    'amount_declared_kobo' => $evidence->amount_declared_kobo,
                    'transfer_reference' => $evidence->transfer_reference,
                ]
            );

            AuditLog::record(
                action: 'service_payment_evidence_submitted',
                auditable: $lockedJob,
                oldValues: ['evidence_review_status' => $job->evidence_review_status],
                newValues: [
                    'evidence_review_status' => ServiceJob::EVIDENCE_SUBMITTED,
                    'evidence_id' => $evidence->id,
                    'amount_declared_kobo' => $evidence->amount_declared_kobo,
                ],
                userId: $customer?->id
            );

            return $evidence;
        });
    }

    /**
     * Authorize and stream evidence file from private disk.
     */
    public function getEvidenceFileStream(
        ServiceJob $job,
        ServicePaymentEvidence $evidence,
        ?User $actor,
        bool $isGuestVerified = false
    ): StreamedResponse {
        if ($evidence->service_job_id !== $job->id) {
            throw new AuthorizationException('Evidence does not belong to this service job.');
        }

        // Authorization Gate
        if ($actor) {
            if ($actor->hasRole('technician')) {
                throw new AuthorizationException('Technicians are forbidden from accessing payment evidence.');
            }

            if ($actor->hasRole('owner') || $actor->hasRole('sales')) {
                // Authorized staff
            } elseif ($job->customer_id === $actor->id) {
                // Authorized customer owning this job
            } else {
                throw new AuthorizationException('Unauthorized access to confidential payment evidence.');
            }
        } elseif (!$isGuestVerified) {
            throw new AuthorizationException('Unverified guest session cannot access payment evidence.');
        }

        if (!Storage::disk('private')->exists($evidence->file_path)) {
            abort(404, 'Evidence file not found in secure storage.');
        }

        return Storage::disk('private')->response($evidence->file_path, $evidence->file_name);
    }
}
