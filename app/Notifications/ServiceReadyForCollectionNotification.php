<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ServiceCollectionCode;
use App\Models\ServiceJob;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceReadyForCollectionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly ServiceJob $job,
        public readonly string $plainCode
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $formattedCode = ServiceCollectionCode::formatCode($this->plainCode);
        $trackingUrl = url("/services/{$this->job->reference}");

        return (new MailMessage)
            ->subject("Ready for Collection: Repair {$this->job->reference} — ASATECHUB")
            ->greeting("Hello {$this->job->customer_name},")
            ->line("Great news! The repair for your {$this->job->device_brand} {$this->job->device_model} (Reference: {$this->job->reference}) is complete, fully settled, and ready for pickup.")
            ->line("Your single-use Collection Verification Code is:")
            ->line("# **{$formattedCode}**")
            ->line("Please present this verification code at our counter when collecting your device. If an authorized representative is picking up on your behalf, share this code with them; they must present a valid government-issued photo ID at the counter.")
            ->action('View Repair Tracking', $trackingUrl)
            ->line("Store Location: ASATECHUB Service Center, Kaduna State, Nigeria.")
            ->line("This collection code is valid for 14 calendar days.")
            ->salutation("Best regards,\nASATECHUB Workshop Operations");
    }
}
