<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ServiceBookingTest extends TestCase
{
    use DatabaseTransactions;

    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        // Customers in ASATECHUB have role_id === null
        $this->customer = User::factory()->create([
            'role_id' => null,
            'is_active' => true,
        ]);
    }

    public function test_guest_can_access_booking_page_with_preselected_category(): void
    {
        $response = $this->get('/services/book?category=projectors');

        $response->assertOk();
    }

    public function test_guest_can_successfully_book_across_all_six_categories(): void
    {
        $categories = [
            'laptops' => ['brand' => 'Lenovo', 'model' => 'ThinkPad T14'],
            'desktops' => ['brand' => 'Dell', 'model' => 'OptiPlex 7090'],
            'projectors' => ['brand' => 'Epson', 'model' => 'EB-X51'],
            'printers' => ['brand' => 'HP', 'model' => 'LaserJet M110w'],
            'accessories' => ['brand' => 'Logitech', 'model' => 'MX Master 3S'],
            'other_ict' => ['brand' => 'Cisco', 'model' => 'Catalyst 2960'],
        ];

        foreach ($categories as $cat => $device) {
            $response = $this->post('/services/book', [
                'customer_name' => "Guest {$cat}",
                'customer_email' => "guest_{$cat}@example.com",
                'customer_phone' => '08033334444',
                'category' => $cat,
                'device_brand' => $device['brand'],
                'device_model' => $device['model'],
                'serial_number' => "SN-{$cat}-123",
                'service_type' => 'repair',
                'reported_fault' => "Device hardware failure reported for {$cat}.",
                'accessories_included' => 'Original power supply',
                'priority' => 'standard',
            ]);

            $response->assertRedirect();

            $job = ServiceJob::where('customer_email', "guest_{$cat}@example.com")->first();
            $this->assertNotNull($job, "Failed to create service job for category {$cat}");
            $this->assertSame($cat, $job->category);
            $this->assertSame(ServiceJob::STATUS_BOOKED, $job->status);
            $this->assertMatchesRegularExpression('/^SRV-\d{4}-\d{4,}$/', $job->reference);
            $this->assertNull($job->customer_id);

            // Verify initial status history
            $this->assertDatabaseHas('service_job_status_histories', [
                'service_job_id' => $job->id,
                'to_status' => ServiceJob::STATUS_BOOKED,
            ]);
        }
    }

    public function test_authenticated_customer_booking_links_user_id(): void
    {
        $response = $this->actingAs($this->customer)->post('/services/book', [
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => '08099887766',
            'category' => 'laptops',
            'device_brand' => 'HP',
            'device_model' => 'EliteBook 840 G7',
            'service_type' => 'maintenance',
            'reported_fault' => 'Routine dust cleaning and thermal paste repasting.',
            'priority' => 'standard',
        ]);

        $response->assertRedirect();

        $job = ServiceJob::where('customer_email', $this->customer->email)->first();
        $this->assertNotNull($job);
        $this->assertSame($this->customer->id, $job->customer_id);
    }

    public function test_booking_validation_rejects_invalid_category_and_short_fault(): void
    {
        $response = $this->post('/services/book', [
            'customer_name' => 'Invalid Test',
            'customer_email' => 'invalid@example.com',
            'customer_phone' => '08011223344',
            'category' => 'smartphones', // Strictly unauthorized category in v1.0
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'service_type' => 'repair',
            'reported_fault' => 'bad', // Short (< 5 chars)
        ]);

        $response->assertSessionHasErrors(['category', 'reported_fault']);
    }

    public function test_booking_idempotency_prevents_duplicate_submissions_within_two_minutes(): void
    {
        $payload = [
            'customer_name' => 'Idempotent User',
            'customer_email' => 'idempotent@example.com',
            'customer_phone' => '08012345678',
            'category' => 'desktops',
            'device_brand' => 'Dell',
            'device_model' => 'Precision 3650',
            'service_type' => 'troubleshooting',
            'reported_fault' => 'Random blue screen crashes on boot.',
            'priority' => 'standard',
        ];

        // First submission
        $response1 = $this->post('/services/book', $payload);
        $response1->assertRedirect();

        $firstJob = ServiceJob::where('customer_email', 'idempotent@example.com')->first();
        $this->assertNotNull($firstJob);

        // Immediate identical second submission
        $response2 = $this->post('/services/book', $payload);
        $response2->assertRedirect();

        // Exactly one job should exist
        $count = ServiceJob::where('customer_email', 'idempotent@example.com')->count();
        $this->assertSame(1, $count);
    }

    public function test_booking_idempotency_allows_distinct_device_bookings_and_expires_after_two_minutes(): void
    {
        $baseEmail = 'multi_device@example.com';
        $basePhone = '08099112233';

        // 1. First Device: Laptop (Lenovo ThinkPad T14)
        $response1 = $this->post('/services/book', [
            'customer_name' => 'Multi Device User',
            'customer_email' => $baseEmail,
            'customer_phone' => $basePhone,
            'category' => 'laptops',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T14',
            'service_type' => 'repair',
            'reported_fault' => 'Display screen flickering constantly.',
            'priority' => 'standard',
        ]);
        $response1->assertRedirect();

        // 2. Second Device: Printer (HP LaserJet M110w) - different category and model
        $response2 = $this->post('/services/book', [
            'customer_name' => 'Multi Device User',
            'customer_email' => $baseEmail,
            'customer_phone' => $basePhone,
            'category' => 'printers',
            'device_brand' => 'HP',
            'device_model' => 'LaserJet M110w',
            'service_type' => 'maintenance',
            'reported_fault' => 'Paper feed roller jam error.',
            'priority' => 'standard',
        ]);
        $response2->assertRedirect();

        // 3. Third Device: Same category and brand, but different model and fault
        $response3 = $this->post('/services/book', [
            'customer_name' => 'Multi Device User',
            'customer_email' => $baseEmail,
            'customer_phone' => $basePhone,
            'category' => 'laptops',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad X1 Carbon',
            'service_type' => 'repair',
            'reported_fault' => 'Battery completely fails to hold charge.',
            'priority' => 'standard',
        ]);
        $response3->assertRedirect();

        // Verify exactly three distinct jobs exist for this customer with distinct references
        $jobs = ServiceJob::where('customer_email', $baseEmail)->get();
        $this->assertCount(3, $jobs);

        $references = $jobs->pluck('reference')->toArray();
        $this->assertCount(3, array_unique($references));

        // 4. Verify duplicate submission within 2 minutes for Job 1 is deduplicated
        $duplicateAttempt = $this->post('/services/book', [
            'customer_name' => 'Multi Device User',
            'customer_email' => $baseEmail,
            'customer_phone' => $basePhone,
            'category' => 'laptops',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T14',
            'service_type' => 'repair',
            'reported_fault' => 'Display screen flickering constantly.',
            'priority' => 'standard',
        ]);
        $duplicateAttempt->assertRedirect();
        $this->assertCount(3, ServiceJob::where('customer_email', $baseEmail)->get());

        // 5. Travel forward 3 minutes (> 2-minute rolling window)
        $this->travel(3)->minutes();

        $allowedSecondBooking = $this->post('/services/book', [
            'customer_name' => 'Multi Device User',
            'customer_email' => $baseEmail,
            'customer_phone' => $basePhone,
            'category' => 'laptops',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T14',
            'service_type' => 'repair',
            'reported_fault' => 'Display screen flickering constantly.',
            'priority' => 'standard',
        ]);
        $allowedSecondBooking->assertRedirect();

        // Now a 4th job is legitimately created after the 2-minute idempotency window
        $this->assertCount(4, ServiceJob::where('customer_email', $baseEmail)->get());
    }

    public function test_online_booking_creates_zero_invoices_or_payments(): void
    {
        $initialOrderCount = \App\Models\Order::count();

        $this->post('/services/book', [
            'customer_name' => 'Nonchargeable User',
            'customer_email' => 'zero_fee@example.com',
            'customer_phone' => '08055667788',
            'category' => 'projectors',
            'device_brand' => 'Epson',
            'device_model' => 'EB-X51',
            'service_type' => 'repair',
            'reported_fault' => 'Lamp indicator blinking red, no display output.',
        ]);

        // Assert order count remains completely unchanged
        $this->assertSame($initialOrderCount, \App\Models\Order::count());
    }
}
