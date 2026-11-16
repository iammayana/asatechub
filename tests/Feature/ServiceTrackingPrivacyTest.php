<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceTrackingPrivacyTest extends TestCase
{
    use DatabaseTransactions;

    protected ServiceJob $job;

    protected function setUp(): void
    {
        parent::setUp();

        $this->job = ServiceJob::create([
            'reference' => 'SRV-2026-9901',
            'customer_name' => 'Privacy Customer',
            'customer_email' => 'privacy@example.com',
            'customer_phone' => '08011223344',
            'category' => 'laptops',
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 7420',
            'serial_number' => 'ABC12345678',
            'service_type' => 'repair',
            'reported_fault' => 'Screen flickering under movement.',
            'status' => 'diagnosing',
            'priority' => 'standard',
        ]);

        ServiceJobStatusHistory::create([
            'service_job_id' => $this->job->id,
            'from_status' => 'received',
            'to_status' => 'diagnosing',
            'customer_note' => 'Display ribbon cable inspected; fault verified.',
            'internal_note' => 'SECRET_TECH_NOTE: Technician suspecting eDP connector cracked. Cost margin ₦15,000.',
        ]);
    }

    public function test_guest_can_verify_tracking_via_email(): void
    {
        $response = $this->post('/services/track/lookup', [
            'reference' => 'SRV-2026-9901',
            'contact' => 'privacy@example.com',
        ]);

        $response->assertRedirect('/services/SRV-2026-9901');
        $response->assertSessionHas('service_verified_SRV-2026-9901', true);
    }

    public function test_guest_can_verify_tracking_via_phone(): void
    {
        $response = $this->post('/services/track/lookup', [
            'reference' => 'SRV-2026-9901',
            'contact' => '08011223344',
        ]);

        $response->assertRedirect('/services/SRV-2026-9901');
    }

    public function test_unmatched_contact_returns_generic_anti_enumeration_error(): void
    {
        $response = $this->post('/services/track/lookup', [
            'reference' => 'SRV-2026-9901',
            'contact' => 'wrong_email@example.com',
        ]);

        $response->assertSessionHasErrors(['contact']);
    }

    public function test_nonexistent_reference_returns_identical_generic_error(): void
    {
        $response = $this->post('/services/track/lookup', [
            'reference' => 'SRV-2026-0000',
            'contact' => 'privacy@example.com',
        ]);

        $response->assertSessionHasErrors(['contact']);
    }

    public function test_unverified_session_cannot_access_tracking_details(): void
    {
        $response = $this->get('/services/SRV-2026-9901');

        $response->assertRedirect('/services/track?ref=SRV-2026-9901');
        $response->assertSessionHas('error');
    }

    public function test_tracking_response_redacts_private_data_and_internal_notes(): void
    {
        $response = $this->withSession(['service_verified_SRV-2026-9901' => true])
            ->get('/services/SRV-2026-9901');

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Services/Track')
            ->has('verifiedJob', fn (Assert $job) => $job
                ->where('reference', 'SRV-2026-9901')
                ->where('serial_number', '•••••••5678') // 11 chars: 7 masked, 4 visible
                ->missing('customer_email') // Redacted
                ->missing('customer_phone') // Redacted
                ->missing('disclosed_fee_kobo') // Zero financial disclosure
                ->has('status_histories.0', fn (Assert $hist) => $hist
                    ->where('customer_note', 'Display ribbon cable inspected; fault verified.')
                    ->missing('internal_note') // Stripped
                    ->etc()
                )
                ->etc()
            )
        );
    }
}
