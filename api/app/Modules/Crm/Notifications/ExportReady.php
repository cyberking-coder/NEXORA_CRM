<?php

declare(strict_types=1);

namespace App\Modules\Crm\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your export is ready". The link opens the app, which checks who is signed in and then
 * hands out a 10-minute download URL: no file link that works for anyone sits in an inbox.
 */
final class ExportReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $exportId,
        private readonly string $what,
        private readonly string $expiresAt,
    ) {
        $this->onQueue('default');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return config('identity.frontend_url').'/settings?'.http_build_query(['section' => 'exports', 'export' => $this->exportId]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your NEXORA export is ready: {$this->what}")
            ->line("Your export of {$this->what} is ready to download.")
            ->action('Download export', $this->url())
            ->line("The file is deleted at {$this->expiresAt} (24 hours after it was made).");
    }
}
