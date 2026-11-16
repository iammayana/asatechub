<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TechnicianRoleIsolationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $tech1;
    protected User $tech2;
    protected User $owner;
    protected ServiceJob $jobAssignedToTech1;
    protected ServiceJob $jobAssignedToTech2;
    protected ServiceJob $unassignedJob;

    protected function setUp(): void
    {
        parent::setUp();

        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);
        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);

        $this->tech1 = User::factory()->create([
            'role_id' => $techRole->id,
            'is_active' => true,
        ]);

        $this->tech2 = User::factory()->create([
            'role_id' => $techRole->id,
            'is_active' => true,
        ]);

        $this->owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        // Job A assigned to Tech 1
        $this->jobAssignedToTech1 = ServiceJob::create([
            'reference' => 'SRV-2026-7701',
            'customer_name' => 'Tech1 Client',
            'customer_email' => 'tech1_client@example.com',
            'customer_phone' => '08011112222',
            'category' => 'laptops',
            'device_brand' => 'Dell',
            'device_model' => 'XPS 15',
            'service_type' => 'repair',
            'reported_fault' => 'Battery swollen.',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => 'standard',
            'assigned_technician_id' => $this->tech1->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->jobAssignedToTech1->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Chassis slightly warped due to battery swell.',
            'disclosed_fee_kobo' => 500000,
            'policy_version' => 'v1.0-2026-11',
            'policy_text_snapshot' => 'Statutory snapshot',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        // Job B assigned to Tech 2
        $this->jobAssignedToTech2 = ServiceJob::create([
            'reference' => 'SRV-2026-7702',
            'customer_name' => 'Tech2 Client',
            'customer_email' => 'tech2_client@example.com',
            'customer_phone' => '08022223333',
            'category' => 'desktops',
            'device_brand' => 'HP',
            'device_model' => 'Z2 Workstation',
            'service_type' => 'troubleshooting',
            'reported_fault' => 'No video on PCIe slot 1.',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => 'urgent',
            'assigned_technician_id' => $this->tech2->id,
            'assigned_at' => now(),
        ]);

        // Job C unassigned
        $this->unassignedJob = ServiceJob::create([
            'reference' => 'SRV-2026-7703',
            'customer_name' => 'Unassigned Client',
            'customer_email' => 'unassigned@example.com',
            'customer_phone' => '08033334444',
            'category' => 'printers',
            'device_brand' => 'Epson',
            'device_model' => 'L3150',
            'service_type' => 'maintenance',
            'reported_fault' => 'Waste ink pad full.',
            'status' => ServiceJob::STATUS_RECEIVED,
            'priority' => 'standard',
            'assigned_technician_id' => null,
        ]);
    }

    public function test_technician_can_access_bench_jobs_listing(): void
    {
        $response = $this->actingAs($this->tech1)->get('/admin/technician/jobs');

        $response->assertOk();
    }

    public function test_technician_workbench_is_strictly_query_scoped_to_assigned_jobs(): void
    {
        $response = $this->actingAs($this->tech1)->get('/admin/technician/jobs');

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Technician/Jobs')
            ->has('jobs.data', 1)
            ->where('jobs.data.0.reference', 'SRV-2026-7701')
        );
    }

    public function test_technician_can_view_own_assigned_job_detail(): void
    {
        $response = $this->actingAs($this->tech1)->get('/admin/technician/jobs/SRV-2026-7701');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Technician/Show')
            ->where('job.reference', 'SRV-2026-7701')
            // Assert financial fee is not leaked in technician payload
            ->missing('job.intake.disclosed_fee_kobo')
        );
    }

    public function test_technician_is_forbidden_from_accessing_unassigned_or_peer_jobs(): void
    {
        // Tech 1 cannot access Job B (assigned to Tech 2)
        $responsePeer = $this->actingAs($this->tech1)->get('/admin/technician/jobs/SRV-2026-7702');
        $responsePeer->assertForbidden();

        // Tech 1 cannot access Job C (unassigned)
        $responseUnassigned = $this->actingAs($this->tech1)->get('/admin/technician/jobs/SRV-2026-7703');
        $responseUnassigned->assertForbidden();
    }

    public function test_reassigning_job_immediately_revokes_previous_technician_access(): void
    {
        // Initially Tech 1 has access
        $this->actingAs($this->tech1)->get('/admin/technician/jobs/SRV-2026-7701')->assertOk();

        // Owner reassigns Job A from Tech 1 to Tech 2
        $this->jobAssignedToTech1->assigned_technician_id = $this->tech2->id;
        $this->jobAssignedToTech1->save();

        // Tech 1 now receives HTTP 403 Forbidden
        $responseRevoked = $this->actingAs($this->tech1)->get('/admin/technician/jobs/SRV-2026-7701');
        $responseRevoked->assertForbidden();

        // Tech 2 now has access
        $this->actingAs($this->tech2)->get('/admin/technician/jobs/SRV-2026-7701')->assertOk();
    }

    public function test_technician_is_strictly_forbidden_from_retail_and_owner_admin_modules(): void
    {
        // 1. Products administration
        $this->actingAs($this->tech1)->get('/admin/products')->assertForbidden();

        // 2. Staff management
        $this->actingAs($this->tech1)->get('/admin/staff')->assertForbidden();

        // 3. Inventory adjustments & receiving
        $this->actingAs($this->tech1)->get('/admin/inventory')->assertForbidden();

        // 4. Reports & financial data
        $this->actingAs($this->tech1)->get('/admin/reports')->assertForbidden();

        // 5. Payment verification queue
        $this->actingAs($this->tech1)->get('/admin/payment-verification')->assertForbidden();
    }

    public function test_deactivated_technician_is_immediately_denied_access(): void
    {
        $this->tech1->is_active = false;
        $this->tech1->deactivated_at = now();
        $this->tech1->save();

        $response = $this->actingAs($this->tech1)->get('/admin/technician/jobs');

        // Middleware EnsureRole or auth should deny inactive users
        $this->assertTrue(in_array($response->getStatusCode(), [302, 401, 403], true));
    }

    public function test_technician_can_update_bench_status_and_diagnostic_notes(): void
    {
        $response = $this->actingAs($this->tech1)->post('/admin/technician/jobs/SRV-2026-7701/status', [
            'status' => ServiceJob::STATUS_IN_REPAIR,
            'diagnostic_notes' => 'Old battery disconnected safely. Battery model 6GTPY replacement installed.',
            'customer_note' => 'Replacement parts installed. Performing charge and discharge bench testing.',
            'internal_note' => 'Cell voltage balanced at 3.85V.',
        ]);

        $response->assertRedirect();

        $job = $this->jobAssignedToTech1->fresh();
        $this->assertSame(ServiceJob::STATUS_IN_REPAIR, $job->status);
        $this->assertSame('Old battery disconnected safely. Battery model 6GTPY replacement installed.', $job->diagnostic_notes);

        $this->assertDatabaseHas('service_job_status_histories', [
            'service_job_id' => $job->id,
            'to_status' => ServiceJob::STATUS_IN_REPAIR,
            'customer_note' => 'Replacement parts installed. Performing charge and discharge bench testing.',
            'internal_note' => 'Cell voltage balanced at 3.85V.',
            'changed_by' => $this->tech1->id,
        ]);
    }
}
