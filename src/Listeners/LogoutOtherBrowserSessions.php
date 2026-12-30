<?php

namespace Miguilim\LaravelStronghold\Listeners;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Miguilim\LaravelStronghold\Stronghold;

class LogoutOtherBrowserSessions
{
    /**
     * Handle the event.
     */
    public function handle(PasswordReset|PasswordUpdatedViaController $event): void
    {
        if (! config('stronghold.logout_sessions_on_password_change', true)) {
            return;
        }

        if ($event instanceof PasswordUpdatedViaController) {
            $event->user->setRememberToken(Str::random(60));
            $event->user->save();
        }

        if (config('session.driver') === 'database') {
            Stronghold::deleteOtherBrowserSessions($event->user);
        }
    }
}
