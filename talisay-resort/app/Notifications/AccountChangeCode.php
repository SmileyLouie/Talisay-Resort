<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The 6-digit code that confirms an email, phone, or password change. */
class AccountChangeCode extends Notification
{
    public function __construct(
        public string $code,
        public string $what,
        public string $name,
        public int $minutes,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $resort = setting('resort_name', 'Talisay Beach Resort');

        return (new MailMessage)
            ->subject("Your {$resort} verification code: {$this->code}")
            ->greeting("Hi {$this->name},")
            ->line("Someone asked to change the {$this->what} on your {$resort} account. To confirm it, enter this code:")
            ->line("**{$this->code}**")
            ->line("The code works for {$this->minutes} minutes. Nothing changes until it is entered.")
            ->line('If you did not ask for this, ignore this email and change your password. Never share this code with anyone, including resort staff.');
    }
}
