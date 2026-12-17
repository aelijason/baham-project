<?php

namespace App\Modules\Verification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class IdentityReviewUpdate extends Notification
{
    use Queueable;

    public function __construct(public readonly string $eventType) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('identity_verification.notice_'.$this->eventType))
            ->line(__('identity_verification.notice_'.$this->eventType))
            ->line(__('identity_verification.'.($this->eventType === 'submitted' ? 'notice_submitted_body' : 'notice_generic_body')))
            ->action(__('identity_verification.title'), route('member.identity-verification'));
    }
}
