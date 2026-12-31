<?php

namespace Miguilim\LaravelStronghold\Listeners;

use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;
use Miguilim\LaravelStronghold\Notifications\TwoFactorDisabled;

class SendTwoFactorDisabledNotification
{
    /**
     * Handle the event.
     */
    public function handle(TwoFactorAuthenticationDisabled $event): void
    {
        if (! in_array('two-factor-disabled-notification', config('stronghold.features', []))) {
            return;
        }

        $column = Fortify::confirmsTwoFactorAuthentication() ? 'two_factor_confirmed_at' : 'two_factor_secret';

        if (! $event->user->wasChanged($column)) {
            return;
        }

        $event->user->notify(new TwoFactorDisabled(request()));
    }
}
