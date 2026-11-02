<?php

namespace Database\Seeders;

use App\Models\LaunchSetting;
use Illuminate\Database\Seeder;

class LaunchSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // Business & Contact
            [
                'key' => 'business.name',
                'group' => LaunchSetting::GROUP_BUSINESS,
                'label' => 'Official Company Name',
                'value' => 'ASATECHUB',
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_CONFIGURED,
                'help_text' => 'Official registered corporate entity name.',
            ],
            [
                'key' => 'business.address',
                'group' => LaunchSetting::GROUP_BUSINESS,
                'label' => 'Kaduna Office Physical Address',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Official physical business premises address in Kaduna State.',
            ],
            [
                'key' => 'business.phone',
                'group' => LaunchSetting::GROUP_BUSINESS,
                'label' => 'Primary Telephone Contact',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Official telephone number for direct voice inquiries.',
            ],
            [
                'key' => 'business.whatsapp',
                'group' => LaunchSetting::GROUP_BUSINESS,
                'label' => 'Official WhatsApp Business Line',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] WhatsApp number for customer chat (WhatsApp CTA button is hidden until supplied).',
            ],
            [
                'key' => 'business.email',
                'group' => LaunchSetting::GROUP_BUSINESS,
                'label' => 'Official Customer Support Email',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Business email address for customer communication.',
            ],

            // Branding
            [
                'key' => 'branding.wordmark_approved',
                'group' => LaunchSetting::GROUP_BRANDING,
                'label' => 'Approved ASATECHUB Wordmark Sign-Off',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Formal Owner confirmation of the new ASATECHUB wordmark, replacing the old ASA TECH logo.',
            ],

            // Bank & Payment
            [
                'key' => 'bank.name',
                'group' => LaunchSetting::GROUP_BANK,
                'label' => 'Official Settlement Bank Name',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Commercial bank holding the official ASATECHUB corporate account.',
            ],
            [
                'key' => 'bank.account_name',
                'group' => LaunchSetting::GROUP_BANK,
                'label' => 'Official Settlement Account Name',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Exact registered account name matching the bank mandate.',
            ],
            [
                'key' => 'bank.account_number',
                'group' => LaunchSetting::GROUP_BANK,
                'label' => 'Official Settlement Account Number (NUBAN)',
                'value' => null,
                'is_secret' => true,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] 10-digit NUBAN account number. Masked outside Owner settings.',
            ],
            [
                'key' => 'bank.payment_instructions',
                'group' => LaunchSetting::GROUP_BANK,
                'label' => 'Checkout Bank Narration Instructions',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Text instructing customer to quote ASH/SRV reference as narration.',
            ],

            // Delivery & Collection
            [
                'key' => 'delivery.kaduna_fee',
                'group' => LaunchSetting::GROUP_DELIVERY,
                'label' => 'Local Kaduna Delivery Fee (₦)',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Flat delivery fee for local deliveries within Kaduna metropolitan area.',
            ],
            [
                'key' => 'delivery.courier_name',
                'group' => LaunchSetting::GROUP_DELIVERY,
                'label' => 'Designated Logistics / Courier Partner',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Name of in-house dispatch team or confirmed regional courier partner.',
            ],

            // Warranty & Policies
            [
                'key' => 'policy.warranty_terms',
                'group' => LaunchSetting::GROUP_POLICY,
                'label' => 'Warranty Coverage and Conditions Terms',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Warranty conditions for new laptops, desktops, and accessories.',
            ],
            [
                'key' => 'policy.refund_terms',
                'group' => LaunchSetting::GROUP_POLICY,
                'label' => 'Customer Refund Eligibility Terms & Window',
                'value' => null,
                'is_secret' => false,
                'is_required_for_launch' => true,
                'status' => LaunchSetting::STATUS_MISSING,
                'help_text' => '[CLIENT TO SUPPLY] Terms under which verified payments are eligible for refunds.',
            ],
        ];

        foreach ($settings as $setting) {
            LaunchSetting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
