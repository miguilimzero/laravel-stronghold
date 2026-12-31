<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PasswordSet extends AccountNotification
{
    /**
     * Get the mail representation of the notification.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $mail = (new MailMessage())
            ->subject(__('A Password Was Set'))
            ->line(__('Your account had no password, and now it has one. It can be used to sign in. We\'re sending you this e-mail to make sure it was you.'))
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->action(__('Reset Password'), route('password.request'))
            ->line(__('If this wasn\'t you, reset your password immediately and check that your email and connected accounts are still yours.'));
    }
}
