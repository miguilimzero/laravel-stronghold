<?php

namespace Miguilim\LaravelStronghold\Http\Controllers;

use Exception;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Miguilim\LaravelStronghold\Models\ConnectedAccount;
use Miguilim\LaravelStronghold\Contracts\CreatesUserFromProvider;
use Miguilim\LaravelStronghold\Contracts\CreatesConnectedAccounts;
use Miguilim\LaravelStronghold\Stronghold;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class OAuthController extends Controller
{
    /**
     * Redirect the user to the provider authentication page.
     */
    public function redirectToProvider(Request $request, string $provider): RedirectResponse|Response
    {
        $this->validateProvider($provider);

        if ($provider === 'telegram') {
            $request->session()->put('stronghold.telegram_state', $state = Str::random(40));

            return response(
                Socialite::driver($provider)
                    ->redirectUrl(config('services.telegram.redirect').'?state='.$state)
                    ->redirect()
            );
        }

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Handle the callback from the provider.
     */
    public function handleProviderCallback(Request $request, StatefulGuard $guard, string $provider): Response
    {
        $this->validateProvider($provider);

        try {
            if ($provider === 'telegram') {
                $this->ensureTelegramState($request);
            }

            $socialUser = Socialite::driver($provider)->user();
        } catch (Exception $e) {
            return redirect()->route('login')->with('error', __('Social login authentication failed. Please try again or contact support if the problem persists.'));
        }

        // New social account (User is logged in and is trying to connect an account)
        if ($guard->check()) {
            $user = $guard->user();

            if ($user->getConnectedAccount($provider) !== null) {
                return redirect()->route('profile.show')->with('error', __('You already have a connected account for this provider.'));
            }

            if (ConnectedAccount::query()
                ->where('provider', $provider)
                ->where('provider_id', $socialUser->getId())
                ->first() !== null) {
                    return redirect()->route('profile.show')->with('error', __('This social account is already connected to another user.'));
            }

            app(CreatesConnectedAccounts::class)->create($user, $provider, $socialUser);

            if (in_array('connected-account-notification', config('stronghold.features', []))) {
                rescue(fn () => $user->notify(new \Miguilim\LaravelStronghold\Notifications\SocialAccountConnected($request, $provider)));
            }

            return redirect()->route('profile.show')->with('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);
        }

        // User is trying to login (or create a new account)
        $connectedAccount = ConnectedAccount::query()
            ->where('provider', $provider)
            ->where('provider_id', $socialUser->getId())
            ->first();

        // Existing connected account - log in the user
        if ($connectedAccount) {
            $user = $connectedAccount->user;

            // A retained connected account an resolve to null
            // when its user is soft-deleted or missing
            if ($user === null) {
                return redirect()->route('login')->with('error', __('The account connected to this social login is no longer available. Please contact support.'));
            }

            if ($response = $this->redirectIfTwoFactorAuthenticatable($request, $user)) {
                return $response;
            }

            $guard->login($user, config('stronghold.socialite_remember', true));

            return redirect()->intended(Fortify::redirects('login'));
        }

        // Not-existing connected account - first check if we have the email address
        if (! $socialUser->getEmail() || empty(trim($socialUser->getEmail()))) {
            return redirect()->route('login')->with('error', __('Email permission is required. Please allow access to your email address information.'));
        }

        // User exists but there is no connected account for such provider
        $userModel = config('auth.providers.users.model');
        if ($userModel::where('email', $socialUser->getEmail())->first()) {
            return redirect()->route('login')->with('error', __('An account with this email address already exists. Please log in with your existing credentials and then connect your social account from your profile page.'));
        }

        // User do not exists - create the account from the provider
        $user = app(CreatesUserFromProvider::class)->create($provider, $socialUser);

        $guard->login($user, config('stronghold.socialite_remember', true));

        return redirect()->intended(Fortify::redirects('login'));
    }

    /**
     * Validate the provider.
     *
     * @throws \InvalidArgumentException
     */
    protected function validateProvider(string $provider): void
    {
        if (! in_array($provider, config('stronghold.socialite_providers', []))) {
            if (config('app.debug')) {
                throw new \InvalidArgumentException("Invalid Stronghold socialite provider: {$provider}");
            }

            abort(404);
        }
    }

    /**
     * Ensure the Telegram callback belongs to a login started in this session.
     *
     * @throws \Laravel\Socialite\Two\InvalidStateException
     */
    protected function ensureTelegramState(Request $request): void
    {
        $expected = $request->session()->pull('stronghold.telegram_state');
        $state = $request->query('state');

        if (! is_string($expected) || ! is_string($state) || ! hash_equals($expected, $state)) {
            throw new InvalidStateException;
        }

        if (abs(time() - (int) $request->query('auth_date')) > 600) {
            throw new InvalidStateException;
        }

        $request->query->remove('state');
    }

    protected function redirectIfTwoFactorAuthenticatable(Request $request, mixed $user): ?Response
    {
        if (Fortify::confirmsTwoFactorAuthentication()) {
            if (optional($user)->two_factor_secret &&
                ! is_null(optional($user)->two_factor_confirmed_at) &&
                in_array(TwoFactorAuthenticatable::class, class_uses_recursive($user))) {
                return $this->twoFactorChallengeResponse($request, $user);
            } else {
                return null;
            }
        }

        if (optional($user)->two_factor_secret &&
            in_array(TwoFactorAuthenticatable::class, class_uses_recursive($user))) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        return null;
    }

    protected function twoFactorChallengeResponse(Request $request, mixed $user): Response
    {
        $request->session()->put([
            'login.id' => $user->getKey(),
            'login.remember' => config('stronghold.socialite_remember', true),
        ]);

        TwoFactorAuthenticationChallenged::dispatch($user);

        return $request->wantsJson()
            ? response()->json(['two_factor' => true])
            : redirect()->route('two-factor.login');
    }
}
