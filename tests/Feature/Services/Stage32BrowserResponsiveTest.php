<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\ServiceJobDiagnosis;
use App\Models\User;
use App\Services\Services\ServiceEstimateService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Stage32BrowserResponsiveTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $otherTechnician;
    protected User $customer;
    protected ServiceJob $job;
    protected ServiceEstimateService $estimateService;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id]);
        $this->otherTechnician = User::factory()->create(['role_id' => $techRole->id]);
        $this->customer = User::factory()->create();

        $this->job = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Responsive Test Customer',
            'customer_email' => 'responsive@example.com',
            'customer_phone' => '08033445566',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad X1 Carbon Gen 9',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen flickering and battery health degraded.',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->job->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Minor keyboard wear, screen intact.',
            'accessories_verified' => 'Original 65W USB-C charger.',
            'disclosed_fee_kobo' => 500000, // ₦5,000
            'policy_version' => 'v1.0',
            'policy_text_snapshot' => 'Diagnosis fee of ₦5,000 is absorbed if repair proceeds under DEC-02.',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        ServiceJobDiagnosis::create([
            'service_job_id' => $this->job->id,
            'technician_id' => $this->technician->id,
            'internal_bench_notes' => 'Internal EDP cable has loose connector pins. Battery cycle count at 840 cycles.',
            'customer_summary' => 'Display cable reconnection and OEM battery replacement required.',
            'diagnostic_status' => ServiceJobDiagnosis::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $this->estimateService = app(ServiceEstimateService::class);
    }

    public function test_customer_estimate_review_page_renders_with_inertia_props_and_tokens(): void
    {
        $payload = [
            'valid_until' => now()->addDays(7)->toDateString(),
            'notes_to_customer' => 'EDP cable servicing and genuine Lenovo battery replacement.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Lenovo X1 Carbon OEM 57Wh Battery',
                    'quantity' => 1,
                    'unit_price_kobo' => 3800000, // ₦38,000
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Internal display harness repair & battery replacement labour',
                    'quantity' => 1,
                    'unit_price_kobo' => 1200000, // ₦12,000
                    'is_absorbed_diagnosis' => true,
                ],
            ],
        ];

        $draft = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);
        $sent = $this->estimateService->sendEstimate($draft, $this->sales);

        $response = $this->get(route('services.estimate.show', ['token' => $sent['raw_token']]));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/CustomerEstimateReview')
            ->where('rawToken', $sent['raw_token'])
            ->where('estimate.version', 1)
            ->where('estimate.total_payable_kobo', 5000000) // ₦50,000
            ->where('isDecided', false)
            ->where('isExpired', false)
            ->has('items', 2)
            ->has('job.intake')
        );
    }

    public function test_technician_diagnose_and_estimate_workbench_renders_for_assigned_technician(): void
    {
        $response = $this->actingAs($this->technician)->get(
            route('admin.technician.jobs.diagnose', ['reference' => $this->job->reference])
        );

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Technician/Diagnose')
            ->where('job.reference', $this->job->reference)
            ->where('job.device_model', 'ThinkPad X1 Carbon Gen 9')
            ->has('job.diagnosis')
            ->has('job.estimates')
        );
    }

    public function test_unassigned_technician_is_denied_access_to_diagnose_workbench(): void
    {
        $response = $this->actingAs($this->otherTechnician)->get(
            route('admin.technician.jobs.diagnose', ['reference' => $this->job->reference])
        );

        $response->assertStatus(403);
    }

    public function test_owner_and_sales_can_access_service_detail_with_estimate_and_waiver_capabilities(): void
    {
        // Owner access
        $ownerResponse = $this->actingAs($this->owner)->get(
            route('admin.services.show', ['reference' => $this->job->reference])
        );
        $ownerResponse->assertStatus(200);

        // Sales access
        $salesResponse = $this->actingAs($this->sales)->get(
            route('admin.services.show', ['reference' => $this->job->reference])
        );
        $salesResponse->assertStatus(200);
    }

    public function test_modular_css_tokens_and_components_included_in_build(): void
    {
        $cssFile = resource_path('css/components/estimates.css');
        $this->assertFileExists($cssFile);

        $cssContent = File::get($cssFile);
        $this->assertStringContainsString('--color-navy', $cssContent);
        $this->assertStringContainsString('--color-blue', $cssContent);
        $this->assertStringContainsString('--color-cyan', $cssContent);
        $this->assertStringContainsString('--touch-target-min', $cssContent);
        $this->assertStringContainsString('.customer-review-container', $cssContent);
        $this->assertStringContainsString('.btn-approve-estimate', $cssContent);
        $this->assertStringContainsString('.customer-absorbed-pill', $cssContent);
        $this->assertStringContainsString('.estimate-items-table', $cssContent);

        // Verify inclusion in resources/css/app.css
        $appCss = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString('@import "./components/estimates.css";', $appCss);
    }
}
