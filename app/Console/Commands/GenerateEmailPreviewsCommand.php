<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\Account\CustomerEmailChangeConfirmMailable;
use App\Mail\Account\CustomerPasswordResetMailable;
use App\Mail\Orders\CancellationRequestedMailable;
use App\Mail\Orders\OrderCancelledMailable;
use App\Mail\Orders\OrderExpiredMailable;
use App\Mail\Orders\OrderPlacedMailable;
use App\Mail\Orders\PaymentEvidenceRejectedMailable;
use App\Mail\Orders\PaymentEvidenceSubmittedStaffMailable;
use App\Mail\Orders\PaymentVerifiedMailable;
use App\Models\Order;
use App\Models\PaymentEvidence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateEmailPreviewsCommand extends Command
{
    protected $signature = 'emails:generate-previews';
    protected $description = 'Generate local standalone HTML preview files for all order transactional emails in _reference/Build/email_previews';

    public function handle(): int
    {
        $dir = base_path('_reference/Build/email_previews');
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        // Create a dummy sample order for preview rendering
        $sampleOrder = new Order([
            'reference' => 'ASH-2026-0142',
            'customer_name' => 'Fatima Yusuf',
            'customer_email' => 'fatima@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Independence Way, Kaduna State',
            'subtotal_kobo' => 72400000,
            'delivery_fee_kobo' => 500000,
            'total_amount_kobo' => 72900000, // ₦729,000 (matching email.html prototype)
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'cancellation_reason' => 'Customer requested cancellation.',
            'cancellation_request_reason' => 'Need to alter items in delivery address.',
            'expires_at' => now()->addHours(24),
        ]);
        $sampleOrder->id = 142;

        $sampleEvidence = new PaymentEvidence([
            'order_id' => 142,
            'transfer_reference' => 'FBN-TRANSFER-992188',
            'amount_declared_kobo' => 72900000,
            'is_latest' => true,
        ]);
        $sampleEvidence->id = 1;

        $previews = [
            'order_placed.html' => new OrderPlacedMailable($sampleOrder),
            'payment_evidence_submitted_staff.html' => new PaymentEvidenceSubmittedStaffMailable($sampleOrder, $sampleEvidence),
            'payment_verified.html' => new PaymentVerifiedMailable($sampleOrder),
            'payment_evidence_rejected.html' => new PaymentEvidenceRejectedMailable($sampleOrder, 'amount_mismatch'),
            'order_expired.html' => new OrderExpiredMailable($sampleOrder),
            'order_cancelled.html' => new OrderCancelledMailable($sampleOrder),
            'cancellation_requested.html' => new CancellationRequestedMailable($sampleOrder),
            'account_password_reset.html' => new CustomerPasswordResetMailable('https://asatechub.com/reset-password/sample-preview-token?email=fatima%40example.com', 60),
            'account_email_change_confirm.html' => new CustomerEmailChangeConfirmMailable('Fatima Yusuf', 'fatima.new@example.com', 'https://asatechub.com/customer/email-change/sample-preview-token', 60),
        ];

        foreach ($previews as $filename => $mailable) {
            $html = $mailable->render();
            File::put($dir . '/' . $filename, $html);
            $this->info("Generated preview: {$filename}");
        }

        $this->info("All email previews successfully written to {$dir}");
        return self::SUCCESS;
    }
}
