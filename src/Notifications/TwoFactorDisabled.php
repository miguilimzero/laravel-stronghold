<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class TwoFactorDisabled extends AccountNotification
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
            ->subject(__('Two Factor Authentication Was Turned Off'))
            ->line(__('Two factor authentication was just turned off in your account. Signing in does not ask for a code anymore. We\'re sending you this e-mail to make sure it was you.'))
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->action(__('Review Your Account'), route('profile.show'))
            ->line(__('If this wasn\'t you, change your password and turn two factor authentication on again immediately.'));
    }
}
