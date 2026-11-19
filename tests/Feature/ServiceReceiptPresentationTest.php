<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LaunchSetting;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\ServiceReceipt;
use App\Models\User;
use App\Services\Services\ServicePaymentVerificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ServiceReceiptPresentationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected User $otherCustomer;
    protected ServicePaymentVerificationService $verificationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->otherCustomer = User::firstOrCreate(
            ['email' => 'other_customer@asatechub.local'],
            [
                'name' => 'Other Customer',
                'phone' => '08099887766',
                'password' => bcrypt('Password123!'),
                'role_id' => null,
            ]
        );

        $this->verificationService = app(ServicePaymentVerificationService::class);

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
    }

    /**
     * Helper to create a fully verified paid job with receipt.
     */
    private function createPaidJobWithReceipt(string $ref, array $estimateItems, array $fittedParts = [], int $verifiedAmountKobo = 0): ServiceJob
    {
        $job = ServiceJob::create([
            'reference' => $ref,
            'customer_id' => $this->customer->id,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 7490',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Diagnostic & repair',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $totalPayableKobo = array_sum(array_column($estimateItems, 'total_price_kobo'));
        $labourSubtotalKobo = array_sum(array_map(
            fn ($item) => ($item['item_type'] ?? '') === 'labour' ? $item['total_price_kobo'] : 0,
            $estimateItems
        ));
        $partsSubtotalKobo = array_sum(array_map(
            fn ($item) => ($item['item_type'] ?? '') === 'part' ? $item['total_price_kobo'] : 0,
            $estimateItems
        ));

        $estimate = ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => $labourSubtotalKobo,
            'parts_subtotal_kobo' => $partsSubtotalKobo,
            'total_payable_kobo' => $totalPayableKobo,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        foreach ($estimateItems as $item) {
            ServiceEstimateItem::create([
                'service_estimate_id' => $estimate->id,
                'item_type' => $item['item_type'],
                'description' => $item['description'],
                'quantity' => $item['quantity'] ?? 1,
                'unit_price_kobo' => $item['unit_price_kobo'] ?? $item['total_price_kobo'],
                'total_price_kobo' => $item['total_price_kobo'],
            ]);
        }

        foreach ($fittedParts as $part) {
            ServiceJobPart::create([
                'service_job_id' => $job->id,
                'requested_by_id' => $this->owner->id,
                'part_name' => $part['part_name'],
                'spec_compatibility' => $part['spec_compatibility'] ?? 'GENERIC-PART',
                'quantity_needed' => $part['quantity'] ?? 1,
                'quantity_fitted' => $part['quantity'] ?? 1,
                'status' => ServiceJobPart::STATUS_FITTED,
            ]);
        }

        $paymentAmount = $verifiedAmountKobo > 0 ? $verifiedAmountKobo : $totalPayableKobo;

        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-' . $ref,
            'verified_amount_kobo' => $paymentAmount,
        ], $this->owner);

        $job->refresh();
        return $job;
    }

    /**
     * Test 1: Mixed parts and labour estimate sums exactly to invoice total
     * without duplicate charges from workshop fitted parts.
     */
    public function test_mixed_parts_and_labour_receipt_presentation_sums_to_invoice_without_duplicate_workshop_charges(): void
    {
        $job = $this->createPaidJobWithReceipt(
            'SRV-2026-7001',
            [
                [
                    'item_type' => 'part',
                    'description' => 'Original 15.6 FHD IPS Replacement Panel',
                    'quantity' => 1,
                    'unit_price_kobo' => 5000000,
                    'total_price_kobo' => 5000000,
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Disassembly, screen replacement & thermal service',
                    'quantity' => 1,
                    'unit_price_kobo' => 2500000,
                    'total_price_kobo' => 2500000,
                ],
            ],
            [
                [
                    'part_name' => '15.6 FHD IPS 30-Pin Matte Screen',
                    'spec_compatibility' => 'N156HCA-EAB',
                    'quantity' => 1,
                ],
            ],
            8000000 // ₦80,000 paid vs ₦75,000 invoice => ₦5,000 excess
        );

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(function ($page) use ($job) {
            $page->component('Services/Receipt')
                ->has('receipt')
                ->where('receipt.total_service_amount_kobo', 7500000) // ₦75,000.00
                ->where('receipt.amount_paid_kobo', $job->latestReceipt->amount_paid_kobo)
                ->where('receipt.balance_remaining_kobo', 0)
                ->where('receipt.status', ServiceReceipt::STATUS_ISSUED);

            // Assert billable line items derived strictly from services_rendered_snapshot.items
            $billableItems = $page->toArray()['props']['receipt']['services_rendered_snapshot']['items'];
            $this->assertCount(2, $billableItems);

            // Billable items sum must equal total_service_amount_kobo (₦75,000.00)
            $sumBillableKobo = array_sum(array_column($billableItems, 'amount_kobo'));
            $this->assertSame(7500000, $sumBillableKobo);

            $descriptions = array_column($billableItems, 'description');
            $this->assertContains('Original 15.6 FHD IPS Replacement Panel', $descriptions);
            $this->assertContains('Disassembly, screen replacement & thermal service', $descriptions);

            // Workshop fitted parts snapshot must be separate and not duplicated in billable table
            $fittedParts = $page->toArray()['props']['receipt']['fitted_parts_snapshot'];
            $this->assertCount(1, $fittedParts);
            $this->assertSame('15.6 FHD IPS 30-Pin Matte Screen', $fittedParts[0]['part_name']);

            // Excess note must confirm ₦5,000 deposit
            $excessNote = $page->toArray()['props']['receipt']['excess_credit_note'];
            $this->assertNotNull($excessNote);
            $this->assertStringContainsString('5,000.00', $excessNote);
        });
    }

    /**
     * Test 2: Pure labour / software service renders cleanly with empty fitted parts snapshot.
     */
    public function test_pure_labour_service_receipt_renders_without_fitted_parts(): void
    {
        $job = $this->createPaidJobWithReceipt(
            'SRV-2026-7002',
            [
                [
                    'item_type' => 'labour',
                    'description' => 'Operating System Reinstallation & Optimization',
                    'quantity' => 1,
                    'unit_price_kobo' => 1500000,
                    'total_price_kobo' => 1500000,
                ],
            ],
            [], // No fitted parts
            1500000
        );

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(function ($page) {
            $page->component('Services/Receipt')
                ->where('receipt.total_service_amount_kobo', 1500000)
                ->where('receipt.amount_paid_kobo', 1500000)
                ->where('receipt.balance_remaining_kobo', 0)
                ->where('receipt.excess_credit_note', null);

            $billableItems = $page->toArray()['props']['receipt']['services_rendered_snapshot']['items'];
            $this->assertCount(1, $billableItems);
            $this->assertSame('labour', $billableItems[0]['type']);
            $this->assertSame(1500000, $billableItems[0]['amount_kobo']);

            $fittedParts = $page->toArray()['props']['receipt']['fitted_parts_snapshot'];
            $this->assertEmpty($fittedParts);
        });
    }

    /**
     * Test 3: Multiple fitted parts in workshop custody snapshot do not inflate
     * billable line items or invoice total.
     */
    public function test_multiple_fitted_parts_in_workshop_snapshot_do_not_inflate_billable_total(): void
    {
        $job = $this->createPaidJobWithReceipt(
            'SRV-2026-7003',
            [
                [
                    'item_type' => 'part',
                    'description' => '16GB DDR4 RAM + 512GB NVMe Upgrade Bundle',
                    'quantity' => 1,
                    'unit_price_kobo' => 6000000,
                    'total_price_kobo' => 6000000,
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Component Installation, Firmware Update & Data Clone',
                    'quantity' => 1,
                    'unit_price_kobo' => 3000000,
                    'total_price_kobo' => 3000000,
                ],
            ],
            [
                [
                    'part_name' => '16GB DDR4 3200MHz SODIMM',
                    'spec_compatibility' => 'RAM-DDR4-16G-3200',
                    'quantity' => 1,
                ],
                [
                    'part_name' => '512GB M.2 NVMe PCIe Gen3 SSD',
                    'spec_compatibility' => 'SSD-NVME-512G',
                    'quantity' => 1,
                ],
            ],
            9000000
        );

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(function ($page) {
            $page->component('Services/Receipt')
                ->where('receipt.total_service_amount_kobo', 9000000)
                ->where('receipt.amount_paid_kobo', 9000000)
                ->where('receipt.balance_remaining_kobo', 0);

            // Billable table has exactly the 2 approved estimate items (₦60k + ₦30k = ₦90k)
            $billableItems = $page->toArray()['props']['receipt']['services_rendered_snapshot']['items'];
            $this->assertCount(2, $billableItems);
            $sumKobo = array_sum(array_column($billableItems, 'amount_kobo'));
            $this->assertSame(9000000, $sumKobo);

            // Workshop fitted hardware section has 2 parts
            $fittedParts = $page->toArray()['props']['receipt']['fitted_parts_snapshot'];
            $this->assertCount(2, $fittedParts);
            $this->assertSame('16GB DDR4 3200MHz SODIMM', $fittedParts[0]['part_name']);
            $this->assertSame('512GB M.2 NVMe PCIe Gen3 SSD', $fittedParts[1]['part_name']);
        });
    }

    /**
     * Test 4: Item type classification preserves diagnostic, part, and labour taxonomy.
     */
    public function test_item_type_taxonomy_preserves_distinct_classifications(): void
    {
        $job = $this->createPaidJobWithReceipt(
            'SRV-2026-7004',
            [
                [
                    'item_type' => 'diagnostic',
                    'description' => 'Comprehensive Logic Board Diagnostic Assessment',
                    'quantity' => 1,
                    'unit_price_kobo' => 500000,
                    'total_price_kobo' => 500000,
                ],
                [
                    'item_type' => 'part',
                    'description' => 'USB-C Charging Port Daughterboard',
                    'quantity' => 1,
                    'unit_price_kobo' => 1200000,
                    'total_price_kobo' => 1200000,
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Ultrasonic Cleaning & Micro-soldering Labour',
                    'quantity' => 1,
                    'unit_price_kobo' => 1800000,
                    'total_price_kobo' => 1800000,
                ],
            ],
            [],
            3500000
        );

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(function ($page) {
            $billableItems = $page->toArray()['props']['receipt']['services_rendered_snapshot']['items'];
            $this->assertCount(3, $billableItems);

            $types = array_column($billableItems, 'type');
            $this->assertContains('diagnostic', $types);
            $this->assertContains('part', $types);
            $this->assertContains('labour', $types);
        });
    }

    /**
     * Test 5: Long multi-item receipt scales cleanly without data truncation,
     * maintaining 100% financial equality across all items.
     */
    public function test_long_multi_item_receipt_scales_cleanly_without_data_loss_or_truncation(): void
    {
        $items = [];
        for ($i = 1; $i <= 10; $i++) {
            $items[] = [
                'item_type' => ($i % 2 === 0) ? 'part' : 'labour',
                'description' => "Enterprise Service Item #{$i}",
                'quantity' => 1,
                'unit_price_kobo' => 1000000 * $i,
                'total_price_kobo' => 1000000 * $i,
            ];
        }

        $workshopParts = [];
        for ($j = 1; $j <= 4; $j++) {
            $workshopParts[] = [
                'part_name' => "Workshop Auxiliary Hardware Part #{$j}",
                'spec_compatibility' => "WSP-AUX-00{$j}",
                'quantity' => 1,
            ];
        }

        $expectedTotalKobo = array_sum(array_column($items, 'total_price_kobo')); // 55,000,000 kobo = ₦550,000

        $job = $this->createPaidJobWithReceipt(
            'SRV-2026-7009',
            $items,
            $workshopParts,
            $expectedTotalKobo
        );

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(function ($page) use ($expectedTotalKobo) {
            $page->component('Services/Receipt')
                ->where('receipt.total_service_amount_kobo', $expectedTotalKobo)
                ->where('receipt.amount_paid_kobo', $expectedTotalKobo)
                ->where('receipt.balance_remaining_kobo', 0);

            $billableItems = $page->toArray()['props']['receipt']['services_rendered_snapshot']['items'];
            $this->assertCount(10, $billableItems);

            $sumKobo = array_sum(array_column($billableItems, 'amount_kobo'));
            $this->assertSame($expectedTotalKobo, $sumKobo);

            $fittedParts = $page->toArray()['props']['receipt']['fitted_parts_snapshot'];
            $this->assertCount(4, $fittedParts);
        });
    }

    /**
     * Test 5A: Owning customer can view their official receipt.
     */
    public function test_owning_customer_can_access_service_receipt(): void
    {
        $job = $this->createPaidJobWithReceipt('SRV-2026-7005', [
            ['item_type' => 'labour', 'description' => 'Diagnostic', 'total_price_kobo' => 1000000],
        ]);

        $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt")
            ->assertStatus(200);
    }

    /**
     * Test 5B: Unauthorized different customer is denied with 403 Forbidden.
     */
    public function test_unauthorized_customer_is_denied_from_other_customers_receipt(): void
    {
        $job = $this->createPaidJobWithReceipt('SRV-2026-7006', [
            ['item_type' => 'labour', 'description' => 'Diagnostic', 'total_price_kobo' => 1000000],
        ]);

        $this->actingAs($this->otherCustomer)
            ->get("/services/{$job->reference}/receipt")
            ->assertStatus(403);
    }

    /**
     * Test 5C: Authorized staff (Owner and Sales) can view any official receipt.
     */
    public function test_authorized_staff_can_access_service_receipt(): void
    {
        $job = $this->createPaidJobWithReceipt('SRV-2026-7007', [
            ['item_type' => 'labour', 'description' => 'Diagnostic', 'total_price_kobo' => 1000000],
        ]);

        $this->actingAs($this->owner)
            ->get("/services/{$job->reference}/receipt")
            ->assertStatus(200);

        $this->actingAs($this->sales)
            ->get("/services/{$job->reference}/receipt")
            ->assertStatus(200);
    }

    /**
     * Test 5D: Unauthenticated guest without verified tracking session is denied with 403 Forbidden.
     */
    public function test_unauthenticated_guest_is_denied_from_service_receipt(): void
    {
        $job = $this->createPaidJobWithReceipt('SRV-2026-7008', [
            ['item_type' => 'labour', 'description' => 'Diagnostic', 'total_price_kobo' => 1000000],
        ]);

        $this->get("/services/{$job->reference}/receipt")
            ->assertStatus(403);
    }
}
