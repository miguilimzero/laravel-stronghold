<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class SignInDetected extends AccountNotification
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
            ->subject(__('Sign In To Your Account Detected'))
            ->line(__('We just detected a new successful sign in to your account. We\'re sending you this e-mail to make sure it was you.'))
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->action(__('Secure Your Account'), route('profile.show'))
            ->line(__('If you did not initiate this request, please secure your account immediately.'));
    }
}
