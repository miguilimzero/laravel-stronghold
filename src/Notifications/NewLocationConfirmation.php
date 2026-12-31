<?php

namespace Miguilim\LaravelStronghold\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;

class NewLocationConfirmation extends AccountNotification implements ShouldBeEncrypted
{
    /**
     * Create a new notification instance.
     */
    public function __construct(Request $request, protected string $confirmationCode)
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
            ->subject(__('New Location Confirmation'))
            ->line(__('We noticed there was an attempt to access your account from a new location. For successful login, please authorize using the following verification code:'))
            ->line(' ')
            ->line('# ' . $this->confirmationCode)
            ->line(' ');

        return $this->addRequestDetails($mail)
            ->line(__('If you did not initiate this request, please change your account password immediately.'));
    }
}
