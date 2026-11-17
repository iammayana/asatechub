<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\ServiceCollectionCode;
use App\Models\ServiceJob;
use App\Models\User;
use App\Notifications\ServiceReadyForCollectionNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ServiceCollectionCodeService
{
    /**
     * Generate a new 6-character Base31 single-use collection verification code for a service job.
     */
    public function generateForJob(ServiceJob $job, ?User $actor = null): ServiceCollectionCode
    {
        return DB::transaction(function () use ($job, $actor) {
            // Revoke any existing active code
            $this->revokeActiveCodes($job, 'superseded_by_new_code', $actor);

            $rawCode = ServiceCollectionCode::generateRawCode();
            $codeHash = ServiceCollectionCode::hash($rawCode);
            $codeEncrypted = ServiceCollectionCode::encryptCode($rawCode);

            $collectionCode = ServiceCollectionCode::create([
                'service_job_id' => $job->id,
                'code_hash' => $codeHash,
                'code_encrypted' => $codeEncrypted,
                'status' => ServiceCollectionCode::STATUS_ACTIVE,
                'failed_attempts' => 0,
                'locked_until' => null,
                'expires_at' => now()->addDays(ServiceCollectionCode::VALIDITY_DAYS),
            ]);

            AuditLog::record(
                action: 'service_collection_code_generated',
                auditable: $job,
                oldValues: [],
                newValues: [
                    'code_id' => $collectionCode->id,
                    'expires_at' => $collectionCode->expires_at->toIso8601String(),
                ],
                userId: $actor?->id
            );

            // Fault-tolerant decoupled notification dispatch
            if ($job->customer_email) {
                try {
                    Notification::route('mail', $job->customer_email)
                        ->notify(new ServiceReadyForCollectionNotification($job, $rawCode));
                } catch (\Throwable $e) {
                    Log::warning("Failed to deliver collection code notification to {$job->customer_email} for {$job->reference}: {$e->getMessage()}");
                }
            }

            return $collectionCode;
        });
    }

    /**
     * Non-consuming counter verification check.
     * Validates the code without marking it consumed or releasing custody.
     *
     * @return array{valid: bool, code_id: int, masked_code: string}
     */
    public function validateCode(ServiceJob $job, string $rawCode): array
    {
        $code = ServiceCollectionCode::where('service_job_id', $job->id)
            ->where('status', ServiceCollectionCode::STATUS_ACTIVE)
            ->lockForUpdate()
            ->first();

        if (!$code) {
            // Check if code was consumed or expired
            $latest = ServiceCollectionCode::where('service_job_id', $job->id)->latest('id')->first();
            if ($latest && $latest->status === ServiceCollectionCode::STATUS_CONSUMED) {
                throw ValidationException::withMessages([
                    'code' => 'This collection verification code has already been consumed upon device handover.',
                ]);
            }
            if ($latest && $latest->isExpired()) {
                throw ValidationException::withMessages([
                    'code' => 'This collection verification code has expired (14-day validity exceeded). Please request a code renewal.',
                ]);
            }

            throw ValidationException::withMessages([
                'code' => 'No active collection verification code found for this service job.',
            ]);
        }

        if ($code->isLocked()) {
            throw ValidationException::withMessages([
                'code' => 'Verification locked due to 3 failed attempts. Please wait 15 minutes or request an Owner override.',
            ]);
        }

        if ($code->isExpired()) {
            $code->update(['status' => ServiceCollectionCode::STATUS_EXPIRED]);
            throw ValidationException::withMessages([
                'code' => 'This collection verification code has expired (14-day validity exceeded). Please request a code renewal.',
            ]);
        }

        if (!$code->matches($rawCode)) {
            $attempts = $code->recordFailedAttempt();
            $remaining = max(0, ServiceCollectionCode::MAX_ATTEMPTS - $attempts);

            if ($attempts >= ServiceCollectionCode::MAX_ATTEMPTS) {
                throw ValidationException::withMessages([
                    'code' => 'Invalid code. Maximum 3 attempts exceeded. Verification locked for 15 minutes.',
                ]);
            }

            throw ValidationException::withMessages([
                'code' => "Invalid collection code. {$remaining} attempt(s) remaining.",
            ]);
        }

        // Reset failed attempts on match
        $code->resetFailedAttempts();

        $formatted = ServiceCollectionCode::formatCode($rawCode);
        $masked = substr($formatted, 0, 3) . '-•••';

        return [
            'valid' => true,
            'code_id' => $code->id,
            'masked_code' => $masked,
        ];
    }

    /**
     * Reissue a fresh collection code for an expired or invalidated case.
     */
    public function reissueCode(ServiceJob $job, User $staff, string $reason): ServiceCollectionCode
    {
        if (!$staff->hasRole('owner') && !$staff->hasRole('sales')) {
            throw new AuthorizationException('Only Owner or Sales staff can reissue collection verification codes.');
        }

        return DB::transaction(function () use ($job, $staff, $reason) {
            $collectionCode = $this->generateForJob($job, $staff);

            AuditLog::record(
                action: 'service_collection_code_reissued',
                auditable: $job,
                oldValues: [],
                newValues: [
                    'code_id' => $collectionCode->id,
                    'reissue_reason' => $reason,
                    'staff_id' => $staff->id,
                ],
                userId: $staff->id
            );

            return $collectionCode;
        });
    }

    /**
     * Revoke all active collection codes for a service job.
     */
    public function revokeActiveCodes(ServiceJob $job, string $reason, ?User $actor = null): int
    {
        $activeCodes = ServiceCollectionCode::where('service_job_id', $job->id)
            ->where('status', ServiceCollectionCode::STATUS_ACTIVE)
            ->get();

        $count = 0;
        foreach ($activeCodes as $code) {
            $code->update([
                'status' => ServiceCollectionCode::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_by_id' => $actor?->id,
                'revoked_reason' => $reason,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * Owner-assisted code recovery: retrieves plaintext code for customer assistance.
     */
    public function ownerAssistedRecovery(ServiceJob $job, User $owner): ?string
    {
        if (!$owner->hasRole('owner')) {
            throw new AuthorizationException('Only an Owner can perform collection code recovery.');
        }

        $code = ServiceCollectionCode::where('service_job_id', $job->id)
            ->where('status', ServiceCollectionCode::STATUS_ACTIVE)
            ->first();

        if (!$code) {
            return null;
        }

        AuditLog::record(
            action: 'service_collection_code_owner_recovered',
            auditable: $job,
            oldValues: [],
            newValues: ['code_id' => $code->id],
            userId: $owner->id
        );

        return $code->decryptCode();
    }
}
