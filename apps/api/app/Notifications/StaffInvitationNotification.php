<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $businessName,
        public readonly string $inviteUrl,
        public readonly string $role,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('You have been invited to Paydock')
            ->greeting('You are invited to join '.$this->businessName)
            ->line('You have been invited to access this Paydock business workspace as '.$this->role.'.')
            ->action('Accept invitation', $this->inviteUrl)
            ->line('This invitation expires in 7 days. If you were not expecting it, you can ignore this email.');
    }
}
