<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\ServiceCollectionCode;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\Services\ServiceCollectionCodeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceCollectionCodeTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected ServiceJob $job;
    protected ServiceCollectionCodeService $codeService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();

        $this->job = ServiceJob::create([
            'reference' => 'SRV-2026-0001',
            'customer_name' => 'Aliyu Mohammed',
            'customer_email' => 'aliyu@example.com',
            'customer_phone' => '08031234567',
            'category' => 'laptop',
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 5420',
            'service_type' => 'repair',
            'reported_fault' => 'Battery replacement required',
            'status' => ServiceJob::STATUS_AWAITING_COLLECTION,
            'paid_amount_kobo' => 3500000,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_FULLY_PAID,
            'priority' => ServiceJob::PRIORITY_STANDARD,
        ]);

        $this->codeService = app(ServiceCollectionCodeService::class);
    }

    public function test_base31_alphabet_contains_exactly_31_symbols(): void
    {
        $alphabet = ServiceCollectionCode::ALPHABET;
        $this->assertSame(31, strlen($alphabet));
        $this->assertStringNotContainsString('0', $alphabet);
        $this->assertStringNotContainsString('1', $alphabet);
        $this->assertStringNotContainsString('I', $alphabet);
        $this->assertStringNotContainsString('L', $alphabet);
        $this->assertStringNotContainsString('O', $alphabet);
    }

    public function test_code_generation_produces_6_character_base31_code_with_hash_and_encryption(): void
    {
        $collectionCode = $this->codeService->generateForJob($this->job, $this->owner);

        $this->assertNotNull($collectionCode);
        $this->assertSame($this->job->id, $collectionCode->service_job_id);
        $this->assertSame(ServiceCollectionCode::STATUS_ACTIVE, $collectionCode->status);
        $this->assertSame(64, strlen($collectionCode->code_hash));
        $this->assertNotEmpty($collectionCode->code_encrypted);

        $decrypted = $collectionCode->decryptCode();
        $this->assertNotNull($decrypted);
        $this->assertSame(6, strlen($decrypted));

        for ($i = 0; $i < 6; $i++) {
            $this->assertStringContainsString($decrypted[$i], ServiceCollectionCode::ALPHABET);
        }

        $this->assertTrue($collectionCode->expires_at->isAfter(now()->addDays(13)));
        $this->assertTrue($collectionCode->expires_at->isBefore(now()->addDays(15)));
    }

    public function test_non_consuming_validation_succeeds_without_changing_code_status(): void
    {
        $collectionCode = $this->codeService->generateForJob($this->job, $this->owner);
        $plain = $collectionCode->decryptCode();

        $result = $this->codeService->validateCode($this->job, $plain);

        $this->assertTrue($result['valid']);
        $this->assertSame($collectionCode->id, $result['code_id']);
        $this->assertStringContainsString('•••', $result['masked_code']);

        // Assert code is still ACTIVE and NOT consumed
        $freshCode = $collectionCode->fresh();
        $this->assertSame(ServiceCollectionCode::STATUS_ACTIVE, $freshCode->status);
        $this->assertNull($freshCode->consumed_at);
    }

    public function test_hyphen_insensitive_and_case_insensitive_code_matching(): void
    {
        $collectionCode = $this->codeService->generateForJob($this->job, $this->owner);
        $plain = $collectionCode->decryptCode();
        $formatted = ServiceCollectionCode::formatCode($plain);
        $lowerWithSpaces = '  ' . strtolower($formatted) . '  ';

        $result = $this->codeService->validateCode($this->job, $lowerWithSpaces);
        $this->assertTrue($result['valid']);
    }

    public function test_three_failed_attempts_locks_out_code_for_15_minutes(): void
    {
        $collectionCode = $this->codeService->generateForJob($this->job, $this->owner);

        // Attempt 1: Fail
        try {
            $this->codeService->validateCode($this->job, 'WRONG1');
            $this->fail('Expected ValidationException on attempt 1');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('2 attempt(s) remaining', $e->getMessage());
        }

        // Attempt 2: Fail
        try {
            $this->codeService->validateCode($this->job, 'WRONG2');
            $this->fail('Expected ValidationException on attempt 2');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1 attempt(s) remaining', $e->getMessage());
        }

        // Attempt 3: Fail and Lockout
        try {
            $this->codeService->validateCode($this->job, 'WRONG3');
            $this->fail('Expected ValidationException on attempt 3');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('locked', strtolower($e->getMessage()));
        }

        $fresh = $collectionCode->fresh();
        $this->assertSame(ServiceCollectionCode::STATUS_LOCKED, $fresh->status);
        $this->assertTrue($fresh->isLocked());
        $this->assertTrue($fresh->locked_until->isFuture());

        // Attempt 4: Should be blocked by lockout even if using correct code
        $plain = $collectionCode->decryptCode();
        $this->expectException(ValidationException::class);
        $this->codeService->validateCode($this->job, $plain);
    }

    public function test_expired_code_cannot_be_validated(): void
    {
        $collectionCode = $this->codeService->generateForJob($this->job, $this->owner);
        $collectionCode->update(['expires_at' => now()->subDay()]);

        $plain = $collectionCode->decryptCode();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('expired');
        $this->codeService->validateCode($this->job, $plain);
    }

    public function test_consumed_code_cannot_be_reused_or_validated(): void
    {
        $collectionCode = $this->codeService->generateForJob($this->job, $this->owner);
        $plain = $collectionCode->decryptCode();

        $collectionCode->consume($this->sales);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('already been consumed');
        $this->codeService->validateCode($this->job, $plain);
    }

    public function test_reissue_code_revokes_old_code_and_creates_fresh_14_day_code(): void
    {
        $oldCode = $this->codeService->generateForJob($this->job, $this->owner);
        $newCode = $this->codeService->reissueCode($this->job, $this->sales, 'Customer lost original code email');

        $this->assertNotSame($oldCode->id, $newCode->id);
        $this->assertSame(ServiceCollectionCode::STATUS_REVOKED, $oldCode->fresh()->status);
        $this->assertSame(ServiceCollectionCode::STATUS_ACTIVE, $newCode->status);
    }
}
