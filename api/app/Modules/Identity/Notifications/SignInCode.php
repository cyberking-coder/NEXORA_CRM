<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SignInCode extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $code)
    {
        $this->onQueue('critical');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your NEXORA sign-in code: '.$this->code)
            ->line('Use this code to sign in to NEXORA:')
            ->line('**'.$this->code.'**')
            ->line('It expires in 10 minutes. If you didn’t try to sign in, you can ignore this email.');
    }
}
