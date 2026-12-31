<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PasswordChanged extends AccountNotification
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
            ->subject(__('Your Password Was Changed'))
            ->line(__('The password of your account was just changed. We\'re sending you this e-mail to make sure it was you.'))
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->action(__('Reset Password'), route('password.request'))
            ->line(__('If this wasn\'t you, reset your password immediately and check that your email and connected accounts are still yours.'));
    }
}
