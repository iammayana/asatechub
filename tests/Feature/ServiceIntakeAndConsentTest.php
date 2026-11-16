<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LaunchSetting;
use App\Models\Role;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceIntakeAndConsentTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected ServiceJob $bookedJob;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales']);

        $this->owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $this->sales = User::factory()->create([
            'role_id' => $salesRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'role_id' => null,
            'is_active' => true,
        ]);

        $this->bookedJob = ServiceJob::create([
            'reference' => 'SRV-2026-8801',
            'customer_name' => 'Intake Customer',
            'customer_email' => 'intake_cust@example.com',
            'customer_phone' => '08022334455',
            'category' => 'laptops',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad X1 Carbon',
            'service_type' => 'repair',
            'reported_fault' => 'No power when plugged in.',
            'status' => ServiceJob::STATUS_BOOKED,
            'priority' => 'standard',
        ]);
    }

    public function test_counter_intake_fails_closed_if_diagnosis_fee_is_unconfigured(): void
    {
        // Ensure diagnosis fee is missing / unconfigured
        LaunchSetting::where('key', 'service_diagnosis_fee_kobo')->delete();
        LaunchSetting::where('key', 'service.diagnosis_fee_kobo')->delete();

        $response = $this->actingAs($this->sales)->post('/admin/services/intake', [
            'service_job_id' => $this->bookedJob->id,
            'physical_condition_notes' => 'Minor bottom cover scratch.',
            'accessories_verified' => 'Original 65W Type-C adapter',
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $response->assertSessionHasErrors(['diagnosis_fee']);

        // Assert job status remains booked (intake not performed)
        $this->assertSame(ServiceJob::STATUS_BOOKED, $this->bookedJob->fresh()->status);
        $this->assertNull($this->bookedJob->fresh()->intake);
    }

    public function test_counter_intake_succeeds_when_diagnosis_fee_is_configured(): void
    {
        // Configure standard diagnosis fee: ₦5,000 (500,000 kobo)
        LaunchSetting::set('service_diagnosis_fee_kobo', '500000', LaunchSetting::GROUP_POLICY, 'Technical Diagnosis Fee');

        $response = $this->actingAs($this->sales)->post('/admin/services/intake', [
            'service_job_id' => $this->bookedJob->id,
            'physical_condition_notes' => 'Minor scratch on top lid. Clean screen.',
            'accessories_verified' => 'Original Lenovo 65W AC Adapter',
            'consent_method' => 'in_person_digital_counter_tick',
            'device_passcode_provided' => true,
            'priority' => 'urgent',
        ]);

        $response->assertRedirect('/admin/services/SRV-2026-8801');

        $job = $this->bookedJob->fresh();
        $this->assertSame(ServiceJob::STATUS_RECEIVED, $job->status);
        $this->assertSame('urgent', $job->priority);
        $this->assertTrue($job->device_passcode_provided);

        // Verify legal intake and consent snapshot
        $intake = $job->intake;
        $this->assertNotNull($intake);
        $this->assertSame(500000, $intake->disclosed_fee_kobo);
        $this->assertSame('v1.0-2026-11', $intake->policy_version);
        $this->assertStringContainsString('DEC-02 Fee Credited Policy', $intake->policy_text_snapshot);
        $this->assertSame('in_person_digital_counter_tick', $intake->consent_method);
        $this->assertSame($this->sales->id, $intake->intake_staff_id);

        // Verify status history
        $this->assertDatabaseHas('service_job_status_histories', [
            'service_job_id' => $job->id,
            'from_status' => ServiceJob::STATUS_BOOKED,
            'to_status' => ServiceJob::STATUS_RECEIVED,
            'changed_by' => $this->sales->id,
        ]);
    }

    public function test_verbal_consent_requires_mandatory_staff_attestation_note(): void
    {
        LaunchSetting::set('service_diagnosis_fee_kobo', '500000', LaunchSetting::GROUP_POLICY, 'Technical Diagnosis Fee');

        $response = $this->actingAs($this->sales)->post('/admin/services/intake', [
            'service_job_id' => $this->bookedJob->id,
            'physical_condition_notes' => 'Good condition.',
            'consent_method' => 'in_person_verbal_staff_recorded',
            // Missing staff_attestation_note
        ]);

        $response->assertSessionHasErrors(['staff_attestation_note']);
    }

    public function test_private_photos_are_stored_securely_and_streamed_with_authorization(): void
    {
        LaunchSetting::set('service_diagnosis_fee_kobo', '500000', LaunchSetting::GROUP_POLICY, 'Technical Diagnosis Fee');

        $photo1 = UploadedFile::fake()->image('chassis_top.jpg', 800, 600);
        $photo2 = UploadedFile::fake()->image('chassis_bottom.png', 800, 600);

        $response = $this->actingAs($this->owner)->post('/admin/services/intake', [
            'service_job_id' => $this->bookedJob->id,
            'physical_condition_notes' => 'Photos captured at bench intake.',
            'consent_method' => 'in_person_digital_counter_tick',
            'photos' => [$photo1, $photo2],
        ]);

        $response->assertRedirect('/admin/services/SRV-2026-8801');

        $intake = $this->bookedJob->fresh()->intake;
        $this->assertNotNull($intake);
        $this->assertCount(2, $intake->intake_photos);

        // Owner can stream photo
        $streamResponse = $this->actingAs($this->owner)->get('/admin/services/SRV-2026-8801/photos/0');
        $streamResponse->assertOk();

        // Unauthenticated access forbidden (log out owner first)
        auth()->logout();
        $guestResponse = $this->get('/admin/services/SRV-2026-8801/photos/0');
        $guestResponse->assertRedirect('/login');

        // Customer access forbidden
        $customerResponse = $this->actingAs($this->customer)->get('/admin/services/SRV-2026-8801/photos/0');
        $customerResponse->assertForbidden();
    }
}
