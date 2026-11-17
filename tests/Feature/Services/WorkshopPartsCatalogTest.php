<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\StockAlert;
use App\Models\User;
use App\Models\WorkshopPart;
use App\Services\Services\WorkshopPartsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopPartsCatalogTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected WorkshopPartsService $partsService;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id]);

        $this->partsService = app(WorkshopPartsService::class);
    }

    public function test_owner_can_view_parts_catalog_and_see_cost_prices(): void
    {
        WorkshopPart::create([
            'name' => '15.6 FHD IPS Screen',
            'part_number' => 'WSP-SCR-156-FHD',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 10,
            'allocated' => 2,
            'low_stock_threshold' => 2,
            'cost_price_kobo' => 2800000, // ₦28,000
            'selling_price_kobo' => 3500000,
        ]);

        $response = $this->actingAs($this->owner)->get(route('admin.workshop.parts.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) =>
            $page->component('Admin/Workshop/PartsCatalog')
                ->where('isOwner', true)
                ->has('parts', 1)
                ->where('parts.0.cost_price_kobo', 2800000)
        );
    }

    public function test_sales_can_view_parts_catalog_but_cost_prices_are_hidden(): void
    {
        WorkshopPart::create([
            'name' => '15.6 FHD IPS Screen',
            'part_number' => 'WSP-SCR-156-FHD-2',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 10,
            'allocated' => 2,
            'low_stock_threshold' => 2,
            'cost_price_kobo' => 2800000,
            'selling_price_kobo' => 3500000,
        ]);

        $response = $this->actingAs($this->sales)->get(route('admin.workshop.parts.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) =>
            $page->component('Admin/Workshop/PartsCatalog')
                ->where('isOwner', false)
                ->has('parts', 1)
                ->missing('parts.0.cost_price_kobo')
        );
    }

    public function test_technician_cannot_access_admin_parts_catalog(): void
    {
        $response = $this->actingAs($this->technician)->get(route('admin.workshop.parts.index'));

        $response->assertForbidden();
    }

    public function test_creating_countable_part_defaults_threshold_to_two(): void
    {
        $response = $this->actingAs($this->owner)->post(route('admin.workshop.parts.store'), [
            'name' => 'Laptop Keyboard Dell 5400',
            'part_number' => 'WSP-KBD-DELL-5400',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 5,
            'cost_price_kobo' => 750000,
            'selling_price_kobo' => 1200000,
        ]);

        $response->assertRedirect();

        $part = WorkshopPart::where('part_number', 'WSP-KBD-DELL-5400')->first();
        $this->assertNotNull($part);
        $this->assertEquals(2, $part->low_stock_threshold, 'Countable part default threshold must be 2 per POL-3.3-02');
        $this->assertEquals(5, $part->on_hand);
        $this->assertEquals(0, $part->allocated);
        $this->assertEquals(5, $part->available);
    }

    public function test_creating_consumable_part_stores_base_integer_units(): void
    {
        $response = $this->actingAs($this->owner)->post(route('admin.workshop.parts.store'), [
            'name' => 'Arctic MX-4 Thermal Paste',
            'part_number' => 'WSP-CSM-MX4-4G',
            'category' => WorkshopPart::CATEGORY_ACCESSORIES,
            'unit_of_measure' => 'tubes',
            'on_hand' => 12,
            'low_stock_threshold' => 3,
            'cost_price_kobo' => 350000,
            'selling_price_kobo' => 500000,
        ]);

        $response->assertRedirect();

        $part = WorkshopPart::where('part_number', 'WSP-CSM-MX4-4G')->first();
        $this->assertNotNull($part);
        $this->assertEquals('tubes', $part->unit_of_measure);
        $this->assertEquals(12, $part->on_hand);
        $this->assertEquals(3, $part->low_stock_threshold);
    }

    public function test_owner_can_update_threshold_but_sales_cannot(): void
    {
        $part = WorkshopPart::create([
            'name' => '8GB DDR4 SO-DIMM',
            'part_number' => 'WSP-RAM-DDR4-8GB',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 5,
            'allocated' => 0,
            'low_stock_threshold' => 2,
            'cost_price_kobo' => 1200000,
            'selling_price_kobo' => 1800000,
        ]);

        // Sales attempt -> 403 Forbidden
        $salesResp = $this->actingAs($this->sales)->post(route('admin.workshop.parts.threshold', $part->id), [
            'low_stock_threshold' => 4,
        ]);
        $salesResp->assertForbidden();

        // Owner attempt -> 200/Redirect
        $ownerResp = $this->actingAs($this->owner)->post(route('admin.workshop.parts.threshold', $part->id), [
            'low_stock_threshold' => 4,
        ]);
        $ownerResp->assertRedirect();

        $part->refresh();
        $this->assertEquals(4, $part->low_stock_threshold);
    }

    public function test_low_stock_alert_evaluates_strictly_on_on_hand_per_pol_3_3_02(): void
    {
        $part = WorkshopPart::create([
            'name' => 'Type-C Charging Port Board',
            'part_number' => 'WSP-PRT-TPC-01',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 3,
            'allocated' => 2, // available = 1, but on_hand = 3 (> threshold 2)
            'low_stock_threshold' => 2,
            'cost_price_kobo' => 450000,
            'selling_price_kobo' => 800000,
        ]);

        $this->partsService->evaluateStock($part);

        $alertCount = StockAlert::where('alertable_type', WorkshopPart::class)
            ->where('alertable_id', $part->id)
            ->open()
            ->count();

        // On hand is 3, threshold is 2, so NOT low stock even though available is 1
        $this->assertEquals(0, $alertCount, 'POL-3.3-02 dictates alert evaluates strictly on on_hand, not available');

        // Now decrement on_hand to 2 (<= threshold)
        $part->on_hand = 2;
        $part->save();
        $this->partsService->evaluateStock($part);

        $alert = StockAlert::where('alertable_type', WorkshopPart::class)
            ->where('alertable_id', $part->id)
            ->open()
            ->first();

        $this->assertNotNull($alert, 'Alert must be created when on_hand <= threshold');

        // Deduplication test: re-evaluating should not create duplicate alert
        $this->partsService->evaluateStock($part);
        $totalAlerts = StockAlert::where('alertable_type', WorkshopPart::class)
            ->where('alertable_id', $part->id)
            ->open()
            ->count();
        $this->assertEquals(1, $totalAlerts, 'Only one open alert per part should exist');

        // Auto-resolve when on_hand exceeds threshold
        $part->on_hand = 5;
        $part->save();
        $this->partsService->evaluateStock($part);

        $openAlerts = StockAlert::where('alertable_type', WorkshopPart::class)
            ->where('alertable_id', $part->id)
            ->open()
            ->count();
        $this->assertEquals(0, $openAlerts, 'Alert must auto-resolve when on_hand exceeds threshold');
    }
}
