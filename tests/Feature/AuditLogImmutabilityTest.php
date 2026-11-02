<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

class AuditLogImmutabilityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
    }

    public function test_audit_log_records_event_with_actor_and_metadata(): void
    {
        $log = AuditLog::record(
            action: 'test.action_occurred',
            auditable: $this->owner,
            oldValues: ['status' => 'pending'],
            newValues: ['status' => 'approved'],
            userId: $this->owner->id
        );

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'test.action_occurred',
            'user_id' => $this->owner->id,
        ]);

        $this->assertEquals('pending', $log->old_values['status']);
        $this->assertEquals('approved', $log->new_values['status']);
    }

    public function test_sensitive_attributes_are_automatically_masked_in_audit_payload(): void
    {
        $sensitiveData = [
            'account_number' => '0123456789',
            'bank_account_number' => '9876543210',
            'password' => 'SuperSecret123!',
            'token' => 'random_api_token_abc123',
            'non_sensitive' => 'safe_display_value',
        ];

        $log = AuditLog::record(
            action: 'test.masking_verification',
            auditable: null,
            oldValues: null,
            newValues: $sensitiveData,
            userId: $this->owner->id
        );

        $this->assertEquals('••••6789', $log->new_values['account_number']);
        $this->assertEquals('••••3210', $log->new_values['bank_account_number']);
        $this->assertEquals('[MASKED_SECRET]', $log->new_values['password']);
        $this->assertEquals('[MASKED_SECRET]', $log->new_values['token']);
        $this->assertEquals('safe_display_value', $log->new_values['non_sensitive']);
    }

    public function test_audit_logs_are_immutable_and_cannot_be_updated(): void
    {
        $log = AuditLog::record(
            action: 'test.immutable_event',
            auditable: null,
            oldValues: null,
            newValues: ['foo' => 'bar'],
            userId: $this->owner->id
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and immutable. Updates are strictly forbidden.');

        $log->update(['action' => 'tampered.action']);
    }

    public function test_audit_logs_cannot_be_saved_after_creation(): void
    {
        $log = AuditLog::record(
            action: 'test.save_tamper_event',
            auditable: null,
            oldValues: null,
            newValues: ['foo' => 'bar'],
            userId: $this->owner->id
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and immutable. Updates are strictly forbidden.');

        $log->action = 'tampered.action';
        $log->save();
    }

    public function test_audit_logs_cannot_be_deleted(): void
    {
        $log = AuditLog::record(
            action: 'test.undeletable_event',
            auditable: null,
            oldValues: null,
            newValues: ['foo' => 'bar'],
            userId: $this->owner->id
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and immutable. Deletion is strictly forbidden.');

        $log->delete();
    }

    public function test_eloquent_query_bulk_updates_are_forbidden(): void
    {
        $log = AuditLog::record(
            action: 'test.query_update_event',
            auditable: null,
            oldValues: null,
            newValues: ['foo' => 'bar'],
            userId: $this->owner->id
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and immutable. Eloquent query updates are strictly forbidden.');

        AuditLog::where('id', $log->id)->update(['action' => 'bulk_tamper']);
    }

    public function test_eloquent_query_bulk_deletions_are_forbidden(): void
    {
        $log = AuditLog::record(
            action: 'test.query_delete_event',
            auditable: null,
            oldValues: null,
            newValues: ['foo' => 'bar'],
            userId: $this->owner->id
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and immutable. Eloquent query deletions are strictly forbidden.');

        AuditLog::where('id', $log->id)->delete();
    }
}
