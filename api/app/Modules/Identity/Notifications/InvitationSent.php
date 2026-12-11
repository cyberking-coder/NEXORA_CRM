<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InvitationSent extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly string $tenantName,
        private readonly string $inviterName,
        private readonly string $role,
    ) {
        $this->onQueue('critical');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return config('identity.frontend_url').'/accept-invite?'.http_build_query(['token' => $this->token]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->inviterName.' invited you to '.$this->tenantName.' on NEXORA')
            ->line($this->inviterName.' invited you to join '.$this->tenantName.' as '.$this->role.'.')
            ->action('Accept invitation', $this->url())
            ->line('The invitation expires in '.config('identity.invitation_days').' days.');
    }
}
