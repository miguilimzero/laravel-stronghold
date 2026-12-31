<?php

namespace Miguilim\LaravelStronghold\Listeners;

use Illuminate\Auth\Events\PasswordReset;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Miguilim\LaravelStronghold\Notifications\PasswordChanged;

use function Illuminate\Support\defer;

class SendPasswordChangedNotification
{
    /**
     * Handle the event.
     */
    public function handle(PasswordReset|PasswordUpdatedViaController $event): void
    {
        if (! in_array('password-changed-notification', config('stronghold.features', []))) {
            return;
        }

        $notification = new PasswordChanged(request());

        defer(fn () => $event->user->notify($notification), always: true);
    }
}
