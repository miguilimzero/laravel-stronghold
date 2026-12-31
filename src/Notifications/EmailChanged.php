<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class EmailChanged extends AccountNotification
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
            ->subject(__('Your Email Was Changed'))
            ->line(__('The email of your account was just changed to another one. This address does not receive the emails of your account anymore.'))
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->action(__('Go To :app', ['app' => config('app.name')]), url('/'))
            ->line(__('If this wasn\'t you, contact us immediately. This address can\'t be used to reset your password anymore.'));
    }
}
