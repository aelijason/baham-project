<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationCode extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('otp.subject'))
            ->greeting(__('identity.hello'))
            ->line(__('otp.mail_intro'))
            ->line('**'.$this->code.'**')
            ->line(__('otp.mail_expiry', ['minutes' => $this->minutes]))
            ->line(__('otp.mail_safety'))
            ->salutation(__('identity.salutation'));
    }
}
