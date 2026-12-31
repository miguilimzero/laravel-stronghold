<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TwoFactorDisabled extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(protected Request $request)
    {
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param mixed $notifiable
     *
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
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
        $ipAddress = $this->request->ip();
        $userAgent = new \WhichBrowser\Parser($this->request->userAgent());
        $currentDate = '**' . now() . '**';

        return (new MailMessage())
            ->subject(__('Two Factor Authentication Was Turned Off'))
            ->line(__('Two factor authentication was just turned off in your account. Signing in does not ask for a code anymore. We\'re sending you this e-mail to make sure it was you.'))
            ->line(' ')
            ->line(__('Request made at :date.', ['date' => $currentDate]))
            ->line(__('User Agent: :agent.', ['agent' => "**{$userAgent->toString()}**"]))
            ->line(__('IP Address: :ip.', ['ip' => "**{$ipAddress}**"]))
            ->action(__('Review Your Account'), route('profile.show'))
            ->line(__('If this wasn\'t you, change your password and turn two factor authentication on again immediately.'));
    }
}
