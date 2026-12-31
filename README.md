# Laravel Stronghold

Laravel Stronghold is an extended version of Laravel Fortify that adds profile management, social authentication, and enhanced security features to your Laravel application. It provides a robust authentication foundation with OAuth support, new location confirmation, and user profile management out of the box.

## Contents

- [Installation](#installation)
- [Configuration](#configuration)
- [Usage](#usage)
  - [Editing Profile Action](#editing-profile-action)
  - [Enabling Features](#enabling-features)
  - [OAuth Authentication](#oauth-authentication)
  - [User Traits](#user-traits)
  - [Customizing Views](#customizing-views)
  - [Custom New Location Detection](#custom-new-location-detection)
  - [Checking Profile Photos](#checking-profile-photos)
  - [Logging Out Sessions On Password Change](#logging-out-sessions-on-password-change)
  - [Sending Emails](#sending-emails)
  - [Session Status Messages](#session-status-messages)
- [License](#license)

## Installation

You can install the package via composer:

```sh
composer require miguilim/laravel-stronghold
```
> [!NOTE]
> If you have Laravel Fortify installed in your `composer.json`, please remove it as this package extends Fortify's functionality.

After installation, run the install command:

```sh
php artisan stronghold:install
```

This will publish the configuration file, migrations, and action stubs.

Run the migrations:

```sh
php artisan migrate
```

## Configuration

First, add the OAuth provider configurations to your `config/services.php` file:

```php
'github' => [
    'client_id' => env('GITHUB_CLIENT_ID'),
    'client_secret' => env('GITHUB_CLIENT_SECRET'),
    'redirect' => '/oauth/github/callback',
],

'google' => [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect' => '/oauth/google/callback',
],

// Add other providers as needed...
```

Then add the corresponding environment variables to your `.env` file:

```env
GITHUB_CLIENT_ID=
GITHUB_CLIENT_SECRET=

GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=

# Add other providers as needed...
```

When using Laravel Stronghold with OAuth, you will need to update the default Fortify rate-limiter to support a throttle key without an username input:

```php
RateLimiter::for('login', function (Request $request) {
  $usernameValue = ($request->input(Fortify::username()) !== null)
    ? Str::lower($request->input(Fortify::username()))
    : 'socialite';

  $throttleKey = Str::transliterate($usernameValue.'|'.$request->ip());

  return Limit::perMinute(5)->by($throttleKey);
});
```

If you enable the `confirm-new-location` feature, you will also need to update the default Fortify `two-factor` rate-limiter. The new location page uses the same limiter, but stores the user in `login.confirmation.id` instead of `login.id`. With the default limiter the key is empty on that page, so all users share the same 5 attempts per minute:

```php
RateLimiter::for('two-factor', function (Request $request) {
  $sessionKey = $request->routeIs('confirm-location.login.store')
    ? 'login.confirmation.id'
    : 'login.id';

  return Limit::perMinute(5)->by($request->session()->get($sessionKey) ?? $request->ip());
});
```

## Usage

### Editing Profile Action

This package adds an option to the user to upload a profile photo. You need to change the Fortify `UpdateUserProfileInformation` to support that:

```php
Validator::make($input, [
    'name' => ['required', 'string', 'max:255'],

    'email' => [
        'required',
        'string',
        'email',
        'max:255',
        Rule::unique('users')->ignore($user->id),
    ],

    'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
])->validateWithBag('updateProfileInformation');

if (isset($input['photo'])) {
    $user->updateProfilePhoto($input['photo']);
}

if ($input['email'] !== $user->email &&
    $user instanceof MustVerifyEmail) {
    $this->updateVerifiedUser($user, $input);
} else {
    $user->forceFill([
        'name' => $input['name'],
        'email' => $input['email'],
    ])->save();
}
```

### Enabling Features

Configure which features to enable in `config/stronghold.php`:

```php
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
```

> [!IMPORTANT]
> The `confirm-new-location` feature is not applied when:
> - The user has two-factor authentication (2FA) enabled
> - The user is logging in via OAuth providers

The `connected-account-notification` feature emails the user when a social account is connected to their account from the profile page.

The `password-changed-notification` feature emails the user when their password is updated or reset. It needs the `password.request` route, which Fortify only registers when its `resetPasswords` feature and `views` option are enabled.

The `email-changed-notification` feature emails the old address when the user's email is changed through Fortify's profile information route.

The `two-factor-disabled-notification` feature emails the user when two factor authentication is turned off. It needs the `profile.show` route, which is only registered when Fortify's `views` option is enabled.

The `password-set-notification` feature emails the user when a password is set on an account that had none. It needs the `password.request` route, which Fortify only registers when its `resetPasswords` feature and `views` option are enabled.


### OAuth Authentication

Users can authenticate using OAuth providers:

```
/oauth/{provider}         # Redirect to OAuth provider
/oauth/{provider}/callback # Handle OAuth callback
```

> [!IMPORTANT]
> The `socialite` feature oauth endpoint will:
> If account and provider account are found - authenticate the user.
> If account was found but the provider account is not connected - return an error and ask the user to login and connect the provider account from the profile page.
> If account and provider account were not found - create the account, create the provider account and authenticate the user.

### User Traits

Add the provided traits to your User model to enable additional functionality:

```php
use Miguilim\LaravelStronghold\Traits\HasConnectedAccounts;
use Miguilim\LaravelStronghold\Traits\HasProfilePhoto;

class User extends Authenticatable
{
    use HasConnectedAccounts;
    use HasProfilePhoto;

    // Your existing model code...
}
```

### Customizing Views

Register custom views in your `FortifyServiceProvider`:

```php
use Miguilim\LaravelStronghold\Stronghold;

Stronghold::confirmLocationView(function () {
    return view('auth.confirm-location');
});

Stronghold::profileView(function (array $data) {
    return view('profile.show', $data);
});
```

> [!NOTE]
> It is preferable that if you are using the two factor feature, you set the `confirmPassword` option to `false`.

### Custom New Location Detection

Define custom logic for detecting new locations:

```php
use Miguilim\LaravelStronghold\Stronghold;

Stronghold::detectNewLocationUsing(function ($request, $user) {
    return true; // true if it is a new location (default is always true)
});
```

### Checking Profile Photos

Define custom logic for checking profile photos before they are saved:

```php
use Miguilim\LaravelStronghold\Stronghold;

Stronghold::checkProfilePhotosUsing(function ($photo, $user) {
    return PhotoModerator::isSafe($photo);
});
```

Return `false` to refuse the photo. It runs while the user waits, so set a short timeout and decide what to return when your service is down. Animated GIFs keep all of their frames, so check more than the first one. In `UpdateUserProfileInformation`, call `updateProfilePhoto()` before saving the other fields, so a refused photo leaves nothing half saved.

### Logging Out Sessions On Password Change

When a user updates or resets their password, all of their other browser sessions are logged out and existing "remember me" cookies stop working. The current session stays signed in until it expires. Sessions are only removed with the `database` session driver.

To turn it off, set the option in `config/stronghold.php`:

```php
'logout_sessions_on_password_change' => false,
```

### Sending Emails

Stronghold's emails are queued on your application's default queue connection (`QUEUE_CONNECTION`). With `sync` they are sent instantly, so the page fails when the email fails. A connection that needs a queue worker, like `database`, sends nothing until a worker runs.

To use another connection only for these emails, set it in `config/stronghold.php`:

```php
'notifications_connection' => 'deferred',
```

Laravel's `deferred` connection (12.35 or newer) sends them after the response and needs no queue worker, and a failed email is only logged. If your application defines its own global middleware list, keep `InvokeDeferredCallbacks` in it, or these emails are never sent.

### Session Status Messages

To retrieve human-readable session status messages:

```php
$message = Stronghold::getSessionStatusMessage();
```

This method converts session status keys into localized, human-readable messages for various actions such as password updates, profile changes, two-factor authentication events, and Stronghold-specific events like session logouts or social account connections.

## License

Laravel Stronghold is open-sourced software licensed under the [MIT license](LICENSE).
