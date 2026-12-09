<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountDeleted extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Meetix account has been deleted')
            ->line('Your request to delete your Meetix account has been completed.')
            ->line('Your profile details have been anonymized, and your previous email address is available for a new account.')
            ->line('Booking and payment records are retained where needed for service and financial recordkeeping.')
            ->line('If you did not request this change, please contact Meetix support.');
    }
}
