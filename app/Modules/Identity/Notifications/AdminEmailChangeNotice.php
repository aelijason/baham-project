<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminEmailChangeNotice extends Notification
{
    public function __construct(private string $kind, private ?string $verificationUrl = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Baham administrator email change')->greeting('Hello,');
        if ($this->kind === 'verify') {
            return $message->line('A change to your administrator email was requested. Sign in to your administrator account to confirm this address.')
                ->action('Verify new email address', $this->verificationUrl)
                ->line('The link expires in 30 minutes and can be used once. If you did not request this, contact your administrator.');
        }

        return $message->line($this->kind === 'requested'
            ? 'A change to your administrator email was requested. Your current address remains active until the new address is verified.'
            : 'Your administrator email address has been changed.')
            ->line('If you did not request this, contact your administrator immediately.');
    }
}
