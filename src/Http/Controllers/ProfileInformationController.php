<?php

namespace Miguilim\LaravelStronghold\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Miguilim\LaravelStronghold\Notifications\EmailChanged;

use Laravel\Fortify\Http\Controllers\ProfileInformationController as BaseProfileInformationController;

class ProfileInformationController extends BaseProfileInformationController
{
    /**
     * Update the user's profile information.
     */
    public function update(Request $request, UpdatesUserProfileInformation $updater)
    {
        $oldEmail = $request->user()->email;

        $response = parent::update($request, $updater);

        if (in_array('email-changed-notification', config('stronghold.features', []))
            && ! empty($oldEmail)
            && Str::lower((string) $request->user()->fresh()->email) !== Str::lower($oldEmail)) {
            Notification::route('mail', $oldEmail)->notify(new EmailChanged($request));
        }

        return $response;
    }
}
