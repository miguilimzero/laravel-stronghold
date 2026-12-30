<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SocialAccountConnected extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(protected Request $request, protected string $provider)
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
            ->subject(__('Social Account Connected'))
            ->line(__('A :provider account was just connected to your account and can now be used to sign in. We\'re sending you this e-mail to make sure it was you.', ['provider' => ucfirst($this->provider)]))
            ->line(' ')
            ->line(__('Request made at :date.', ['date' => $currentDate]))
            ->line(__('User Agent: :agent.', ['agent' => "**{$userAgent->toString()}**"]))
            ->line(__('IP Address: :ip.', ['ip' => "**{$ipAddress}**"]))
            ->action(__('Review Your Account'), route('profile.show'))
            ->line(__('If this wasn\'t you, please remove the connected account and secure your account immediately.'));
    }
}
