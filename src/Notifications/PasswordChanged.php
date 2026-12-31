<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordChanged extends Notification
{
    use Queueable;

    protected CarbonInterface $date;

    /**
     * Create a new notification instance.
     */
    public function __construct(protected Request $request)
    {
        $this->date = now();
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
        $currentDate = '**' . $this->date . '**';

        return (new MailMessage())
            ->subject(__('Your Password Was Changed'))
            ->line(__('The password of your account was just changed. We\'re sending you this e-mail to make sure it was you.'))
            ->line(' ')
            ->line(__('Request made at :date.', ['date' => $currentDate]))
            ->line(__('User Agent: :agent.', ['agent' => "**{$userAgent->toString()}**"]))
            ->line(__('IP Address: :ip.', ['ip' => "**{$ipAddress}**"]))
            ->action(__('Reset Password'), route('password.request'))
            ->line(__('If this wasn\'t you, reset your password immediately and check that your email and connected accounts are still yours.'));
    }
}
