<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;

class SocialAccountConnected extends AccountNotification
{
    /**
     * Create a new notification instance.
     */
    public function __construct(Request $request, protected string $provider)
    {
        parent::__construct($request);
    }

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
            ->subject(__('Social Account Connected'))
            ->line(__('A :provider account was just connected to your account and can now be used to sign in. We\'re sending you this e-mail to make sure it was you.', ['provider' => ucfirst($this->provider)]))
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->action(__('Review Your Account'), route('profile.show'))
            ->line(__('If this wasn\'t you, please remove the connected account and secure your account immediately.'));
    }
}
