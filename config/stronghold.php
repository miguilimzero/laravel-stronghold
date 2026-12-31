<?php

return [

    /*
    |--------------------------------------------------------------------------
    | OAuth Providers
    |--------------------------------------------------------------------------
    |
    | This array contains the OAuth providers that your application supports.
    | You may add any provider that is supported by Laravel Socialite.
    |
    */

    'socialite_providers' => [
        'github',
        'google',
    ],

    /*
    |--------------------------------------------------------------------------
    | OAuth Remember
    |--------------------------------------------------------------------------
    |
    | This option controls whether users should be "remembered" by the
    | application when logging in via OAuth providers. When enabled,
    | users will remain logged in for an extended period of time.
    |
    */

    'socialite_remember' => true,

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    |
    | Some of Stronghold's features are optional. You may disable the features
    | by removing them from this array.
    |
    */

    'features' => [
        'confirm-new-location',
        'sign-in-notification',
        'connected-account-notification',
        'password-changed-notification',
        'email-changed-notification',
        'two-factor-disabled-notification',
        'password-set-notification',
        'socialite',
    ],

    /*
    |--------------------------------------------------------------------------
    | Profile Photo Disk
    |--------------------------------------------------------------------------
    |
    | This configuration value determines the default disk that will be used
    | when storing profile photos. Typically this will be the "public" disk.
    |
    */

    'profile_photo_disk' => 'public',

    /*
    |--------------------------------------------------------------------------
    | New Location Confirmation
    |--------------------------------------------------------------------------
    |
    | These settings control how the new location confirmation feature works.
    |
    */

    'new_location_confirmation' => [
        'code_length' => 6,
        'code_expiration' => 30, // minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Logout Sessions On Password Change
    |--------------------------------------------------------------------------
    |
    | This option controls whether the user's other browser sessions should be
    | logged out when the password is updated or reset. The sessions are only
    | removed when your application uses the "database" session driver.
    |
    */

    'logout_sessions_on_password_change' => true,

    /*
    |--------------------------------------------------------------------------
    | Notifications Connection
    |--------------------------------------------------------------------------
    |
    | This option controls the queue connection for Stronghold's emails. The
    | "deferred" connection sends them after the response and needs no queue
    | worker. Set it to null to use your application's default connection.
    |
    */

    'notifications_connection' => 'deferred',
];
