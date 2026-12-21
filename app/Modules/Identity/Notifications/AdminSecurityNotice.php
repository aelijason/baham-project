<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminSecurityNotice extends Notification
{
    public function __construct(private string $title, private string $description) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Baham security: '.$this->title)
            ->greeting('Hello,')->line($this->description)
            ->line('If you did not make this change, secure your account and contact your administrator.');
    }
}
