<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailChanged extends Notification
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
            ->subject(__('Your Email Was Changed'))
            ->line(__('The email of your account was just changed to another one. This address does not receive the emails of your account anymore.'))
            ->line(' ')
            ->line(__('Request made at :date.', ['date' => $currentDate]))
            ->line(__('User Agent: :agent.', ['agent' => "**{$userAgent->toString()}**"]))
            ->line(__('IP Address: :ip.', ['ip' => "**{$ipAddress}**"]))
            ->action(__('Go To :app', ['app' => config('app.name')]), url('/'))
            ->line(__('If this wasn\'t you, contact us immediately. This address can\'t be used to reset your password anymore.'));
    }
}
