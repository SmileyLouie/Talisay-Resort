<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the old email address that the account's email, phone, or password was changed. */
class AccountChanged extends Notification
{
    public function __construct(
        public string $what,
        public string $name,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $resort = setting('resort_name', 'Talisay Beach Resort');

        return (new MailMessage)
            ->subject("The {$this->what} on your {$resort} account was changed")
            ->greeting("Hi {$this->name},")
            ->line("The {$this->what} on your {$resort} account was just changed after the email code was entered.")
            ->line('If this was not you, contact the resort right away so the account can be secured.');
    }
}
