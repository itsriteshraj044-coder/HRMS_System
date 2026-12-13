<?php

namespace App\Notifications\Talent;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Sent to the candidate's email; encrypted on the queue (carries a response token). */
class OfferLetterNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $company,
        public readonly string $job,
        #[\SensitiveParameter] public readonly string $url,
        public readonly Carbon $expiresOn,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = ['company' => $this->company, 'job' => $this->job, 'date' => $this->expiresOn->toFormattedDateString()];

        return (new MailMessage)
            ->subject(__('recruitment.mail.offer_subject', $p))
            ->line(__('recruitment.mail.offer_line', $p))
            ->action(__('recruitment.mail.offer_action'), $this->url)
            ->line(__('recruitment.mail.offer_expiry', $p));
    }
}
