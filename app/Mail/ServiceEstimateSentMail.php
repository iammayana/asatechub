<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ServiceEstimateSentMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public ServiceJob $serviceJob,
        public ServiceEstimate $estimate,
        public string $rawToken
    ) {}

    public function envelope(): Envelope
    {
        $versionLabel = $this->estimate->version > 1 ? "Supplementary Estimate (v{$this->estimate->version})" : "Repair Estimate (v1)";

        return new Envelope(
            subject: "ASATECHUB — {$versionLabel} for {$this->serviceJob->reference}",
        );
    }

    public function content(): Content
    {
        $reviewUrl = url("/services/estimate/{$this->rawToken}");

        return new Content(
            htmlString: <<<HTML
            <div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #0F172A; border: 1px solid #E2E8F0; border-radius: 12px; overflow: hidden;">
                <div style="background-color: #050B50; padding: 24px; color: #FFFFFF; text-align: center;">
                    <h2 style="margin: 0; font-size: 20px; font-weight: 700;">ASATECHUB Workshop</h2>
                    <p style="margin: 6px 0 0 0; font-size: 14px; color: #00C8F8;">Service Quotation & Customer Authorization</p>
                </div>
                <div style="padding: 24px; background-color: #FFFFFF;">
                    <p style="font-size: 16px; margin-top: 0;">Dear <strong>{$this->serviceJob->customer_name}</strong>,</p>
                    <p style="font-size: 14px; line-height: 1.6;">Our technical team has completed the diagnosis for your equipment <strong>({$this->serviceJob->device_brand} {$this->serviceJob->device_model} — {$this->serviceJob->reference})</strong>. An itemized estimate is ready for your review and decision.</p>

                    <div style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0;">
                        <table style="width: 100%; font-size: 14px; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 6px 0; color: #64748B;">Service Reference:</td>
                                <td style="padding: 6px 0; font-weight: 600; text-align: right;">{$this->serviceJob->reference}</td>
                            </tr>
                            <tr>
                                <td style="padding: 6px 0; color: #64748B;">Estimate Version:</td>
                                <td style="padding: 6px 0; font-weight: 600; text-align: right;">v{$this->estimate->version}</td>
                            </tr>
                            <tr>
                                <td style="padding: 6px 0; color: #64748B;">Total Payable on Ready:</td>
                                <td style="padding: 6px 0; font-weight: 700; color: #0737A6; font-size: 16px; text-align: right;">₦{$this->formatCurrency($this->estimate->total_payable_kobo)}</td>
                            </tr>
                        </table>
                    </div>

                    <p style="font-size: 13px; color: #64748B; line-height: 1.5;">Under our approved payment policy, payment is requested only when your repair is completed and marked Ready (pay-on-ready). Approving this estimate authorizes ASATECHUB technicians to proceed with repair.</p>

                    <div style="text-align: center; margin: 30px 0;">
                        <a href="{$reviewUrl}" style="background-color: #0737A6; color: #FFFFFF; padding: 14px 28px; text-decoration: none; border-radius: 8px; font-weight: 600; display: inline-block; font-size: 15px;">Review & Decide Estimate</a>
                    </div>

                    <p style="font-size: 12px; color: #94A3B8; text-align: center;">This single-use decision link is securely bound to your estimate. If you decline, applicable diagnosis terms apply.</p>
                </div>
            </div>
            HTML
        );
    }

    private function formatCurrency(int $kobo): string
    {
        return number_format($kobo / 100, 2);
    }
}
