<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ResetPasswordLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $token, private readonly string $email)
    {
        $this->onQueue('critical');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return config('identity.frontend_url').'/reset-password?'.http_build_query(['token' => $this->token, 'email' => $this->email]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reset your NEXORA password')
            ->line('Someone asked to reset the password for your NEXORA account.')
            ->action('Choose a new password', $this->url())
            ->line('The link expires in 60 minutes. If it wasn’t you, ignore this email: your password stays the same.');
    }
}
