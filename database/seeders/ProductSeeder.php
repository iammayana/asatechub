<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        // STRICT ENVIRONMENT GUARD:
        // ProductSeeder provisions synthetic demonstration items for local and testing UI layouts only.
        // It must NEVER be executed in production or staging environments.
        if (!app()->environment('local', 'testing')) {
            throw new \RuntimeException(
                'ProductSeeder contains synthetic demonstration inventory and cannot be executed in staging or production environments.'
            );
        }

        $categories = Category::all()->keyBy('slug');

        $productsData = [
            // 1. Laptops
            [
                'category_slug' => 'laptops',
                'name' => 'HP ProBook 440 G11',
                'slug' => 'hp-probook-440-g11',
                'brand' => 'HP',
                'spec_summary' => 'Intel Core i5-1335U • 8GB RAM • 512GB SSD • 14" FHD • Windows 11 Pro',
                'specifications' => [
                    'Processor' => 'Intel Core i5-1335U (10 Cores, up to 4.6 GHz)',
                    'Memory' => '8GB DDR4 RAM (Upgradable)',
                    'Storage' => '512GB PCIe NVMe SSD',
                    'Display' => '14.0" Full HD (1920 x 1080) Anti-glare',
                    'Operating System' => 'Windows 11 Pro 64-bit',
                    'Condition' => 'Brand New (Sealed)',
                ],
                'base_price_kobo' => 68500000, // ₦685,000
                'compare_at_price_kobo' => 72000000,
                'is_published' => true,
                'stock' => 12,
            ],
            [
                'category_slug' => 'laptops',
                'name' => 'Lenovo IdeaPad Slim 3',
                'slug' => 'lenovo-ideapad-slim-3',
                'brand' => 'Lenovo',
                'spec_summary' => 'Intel Core i3-1215U • 8GB RAM • 256GB SSD • 15.6" FHD',
                'specifications' => [
                    'Processor' => 'Intel Core i3-1215U',
                    'Memory' => '8GB LPDDR5',
                    'Storage' => '256GB M.2 SSD',
                    'Display' => '15.6" Full HD',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 42000000, // ₦420,000
                'compare_at_price_kobo' => null,
                'is_published' => true,
                'stock' => 8,
            ],
            // 2. Desktops
            [
                'category_slug' => 'desktops',
                'name' => 'Lenovo ThinkCentre Neo 50s Desktop',
                'slug' => 'lenovo-thinkcentre-neo-50s',
                'brand' => 'Lenovo',
                'spec_summary' => 'Intel Core i5-12400 • 8GB RAM • 1TB HDD + 256GB SSD',
                'specifications' => [
                    'Processor' => 'Intel Core i5-12400',
                    'Memory' => '8GB DDR4',
                    'Storage' => '1TB HDD + 256GB SSD',
                    'Form Factor' => 'Small Form Factor (SFF)',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 52000000, // ₦520,000
                'compare_at_price_kobo' => null,
                'is_published' => true,
                'stock' => 5,
            ],
            // 3. Projectors
            [
                'category_slug' => 'projectors',
                'name' => 'Epson EB-X51 3LCD Projector',
                'slug' => 'epson-eb-x51-projector',
                'brand' => 'Epson',
                'spec_summary' => '3,800 Lumens • XGA Resolution • HDMI / USB • Long Lamp Life',
                'specifications' => [
                    'Brightness' => '3,800 Lumens Colour & White Light',
                    'Resolution' => 'XGA (1024 x 768)',
                    'Lamp Life' => 'Up to 12,000 hours in Eco mode',
                    'Connectivity' => 'HDMI, VGA, USB 2.0',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 41000000, // ₦410,000
                'compare_at_price_kobo' => null,
                'is_published' => true,
                'stock' => 3, // Low stock sample
            ],
            // 4. Printers
            [
                'category_slug' => 'printers',
                'name' => 'HP LaserJet M110w Wireless Printer',
                'slug' => 'hp-laserjet-m110w',
                'brand' => 'HP',
                'spec_summary' => 'Compact Mono Laser • Wi-Fi • USB • Up to 21 ppm',
                'specifications' => [
                    'Print Speed' => 'Up to 21 pages per minute (Mono)',
                    'Connectivity' => 'High-speed USB 2.0, Wi-Fi 802.11b/g/n',
                    'Paper Handling' => '150-sheet input tray',
                    'Toner Model' => 'HP 141A Black LaserJet Toner',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 18500000, // ₦185,000
                'compare_at_price_kobo' => 20000000,
                'is_published' => true,
                'stock' => 7,
            ],
            [
                'category_slug' => 'printers',
                'name' => 'Canon PIXMA G3411 All-in-One InkTank',
                'slug' => 'canon-pixma-g3411',
                'brand' => 'Canon',
                'spec_summary' => 'Print, Scan, Copy • High-Yield Refillable Ink Tank • Wi-Fi',
                'specifications' => [
                    'Functions' => 'Wireless Print, Copy, Scan',
                    'Ink System' => '4 High-Yield Refillable Ink Tanks',
                    'Page Yield' => 'Up to 7,000 color / 6,000 black pages',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 24500000, // ₦245,000
                'compare_at_price_kobo' => null,
                'is_published' => true,
                'stock' => 6,
            ],
            // 5. Accessories
            [
                'category_slug' => 'accessories',
                'name' => 'Logitech MK270 Wireless Keyboard & Mouse Combo',
                'slug' => 'logitech-mk270-combo',
                'brand' => 'Logitech',
                'spec_summary' => '2.4GHz Wireless with USB Dongle • Long Battery Life • Full-size Keyboard',
                'specifications' => [
                    'Connection' => '2.4 GHz reliable wireless connection up to 10m',
                    'Keyboard' => 'Full-size layout with 8 hotkeys and spill-resistant design',
                    'Mouse' => 'Compact contoured optical mouse',
                    'Battery Life' => 'Up to 36 months keyboard / 12 months mouse',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 3850000, // ₦38,500
                'compare_at_price_kobo' => null,
                'is_published' => true,
                'stock' => 25,
            ],
            // 6. Other ICT Equipment
            [
                'category_slug' => 'other-ict-equipment',
                'name' => 'APC Back-UPS 650VA 230V AVR',
                'slug' => 'apc-back-ups-650va',
                'brand' => 'APC by Schneider Electric',
                'spec_summary' => 'Automatic Voltage Regulation (AVR) • Surge Protection • Battery Backup',
                'specifications' => [
                    'Output Power Capacity' => '390 Watts / 650VA',
                    'Output Connections' => '4 Universal Sockets with Battery Backup',
                    'Nominal Input Voltage' => '230V',
                    'Surge Energy Rating' => '160 Joules',
                    'Condition' => 'Brand New',
                ],
                'base_price_kobo' => 7500000, // ₦75,000
                'compare_at_price_kobo' => null,
                'is_published' => true,
                'stock' => 10,
            ],
        ];

        foreach ($productsData as $data) {
            $category = $categories->get($data['category_slug']);
            if (!$category) {
                continue;
            }

            $product = Product::firstOrCreate(
                ['slug' => $data['slug']],
                [
                    'category_id' => $category->id,
                    'name' => $data['name'],
                    'brand' => $data['brand'],
                    'spec_summary' => $data['spec_summary'],
                    'specifications' => $data['specifications'],
                    'base_price_kobo' => $data['base_price_kobo'],
                    'compare_at_price_kobo' => $data['compare_at_price_kobo'],
                    'is_published' => $data['is_published'],
                ]
            );

            $inv = Inventory::firstOrCreate(
                ['product_id' => $product->id],
                [
                    'on_hand' => $data['stock'],
                    'reserved' => 0,
                    'low_stock_threshold' => 3,
                    'movement_version' => 1,
                ]
            );

            if ($inv->wasRecentlyCreated) {
                InventoryMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'physical',
                    'inventory_version' => 1,
                    'delta_on_hand' => $data['stock'],
                    'delta_reserved' => 0,
                    'before_on_hand' => 0,
                    'after_on_hand' => $data['stock'],
                    'before_reserved' => 0,
                    'after_reserved' => 0,
                    'reason' => 'restock',
                    'reference_id' => 'INIT-SEED',
                    'notes' => "SYNTHETIC DEMO FIXTURE — initial inventory provisioning for {$product->name}",
                ]);
            }
        }
    }
}
