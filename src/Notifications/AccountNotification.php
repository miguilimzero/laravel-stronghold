<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

abstract class AccountNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected ?string $ipAddress;

    protected string $userAgent;

    protected string $date;

    /**
     * Create a new notification instance.
     */
    public function __construct(Request $request)
    {
        $this->ipAddress = $request->ip();
        $this->userAgent = (new \WhichBrowser\Parser($request->userAgent()))->toString();
        $this->date = (string) now();

        $this->onConnection(config('stronghold.notifications_connection', 'deferred'));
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
     * Add the request details to the mail message.
     */
    protected function addRequestDetails(MailMessage $mail): MailMessage
    {
        return $mail->line(__('Request made at :date.', ['date' => "**{$this->date}**"]))
            ->line(__('User Agent: :agent.', ['agent' => "**{$this->userAgent}**"]))
            ->line(__('IP Address: :ip.', ['ip' => "**{$this->ipAddress}**"]));
    }
}
