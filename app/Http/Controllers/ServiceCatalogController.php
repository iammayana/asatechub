<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LaunchSetting;
use App\Models\ServiceJob;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceCatalogController extends Controller
{
    /**
     * Display the public ICT Services and Computer Repairs catalog.
     */
    public function index(Request $request): Response
    {
        $feeSetting = LaunchSetting::get('service_diagnosis_fee_kobo')
            ?? LaunchSetting::get('service.diagnosis_fee_kobo');

        $feeKobo = is_numeric($feeSetting) ? (int) $feeSetting : null;
        $feeNaira = $feeKobo !== null && $feeKobo > 0 ? number_format($feeKobo / 100, 2) : null;

        $categories = [
            [
                'id' => ServiceJob::CATEGORY_LAPTOPS,
                'name' => 'Laptops & Notebooks',
                'description' => 'Motherboard component repair, screen replacement, hinge rebuilds, battery & power diagnostics, keyboard replacement, liquid damage recovery.',
                'icon' => 'laptop',
            ],
            [
                'id' => ServiceJob::CATEGORY_DESKTOPS,
                'name' => 'Desktops & All-in-Ones',
                'description' => 'Custom build assembly, power supply testing, GPU repair, RAM/storage upgrades, thermal repasting & cooling optimization.',
                'icon' => 'desktop',
            ],
            [
                'id' => ServiceJob::CATEGORY_PROJECTORS,
                'name' => 'Projectors & AV Systems',
                'description' => 'DMD chip replacement, optical lens cleaning, lamp/laser driver repair, ballast unit restoration, HDMI/VGA port repairs.',
                'icon' => 'projector',
            ],
            [
                'id' => ServiceJob::CATEGORY_PRINTERS,
                'name' => 'Printers & Plotters',
                'description' => 'Roller & pickup assembly repairs, printhead unclogging, logic board servicing, carriage calibration, toner/drum maintenance.',
                'icon' => 'printer',
            ],
            [
                'id' => ServiceJob::CATEGORY_ACCESSORIES,
                'name' => 'Computer Accessories & Peripherals',
                'description' => 'External storage diagnostics, adapter repair, mechanical keyboard restoration, audio gear & dock servicing.',
                'icon' => 'accessories',
            ],
            [
                'id' => ServiceJob::CATEGORY_OTHER_ICT,
                'name' => 'Other ICT & Networking Hardware',
                'description' => 'Managed switch & router diagnostics, UPS backup battery rebuilds, server maintenance, firewall hardware support.',
                'icon' => 'network',
            ],
        ];

        return Inertia::render('Services/Index', [
            'categories' => $categories,
            'serviceTypes' => [
                ['id' => ServiceJob::TYPE_REPAIR, 'name' => 'Hardware Repair'],
                ['id' => ServiceJob::TYPE_MAINTENANCE, 'name' => 'Preventive Maintenance'],
                ['id' => ServiceJob::TYPE_TROUBLESHOOTING, 'name' => 'Diagnostic Troubleshooting'],
                ['id' => ServiceJob::TYPE_SOFTWARE_SETUP, 'name' => 'Software & OS Installation'],
            ],
            'diagnosisFeeNaira' => $feeNaira,
            'storeAddress' => LaunchSetting::get('business.address') ?? 'Kaduna, Kaduna State, Nigeria',
            'supportPhone' => LaunchSetting::get('business.phone') ?? '0800-ASATECHUB',
        ]);
    }
}
