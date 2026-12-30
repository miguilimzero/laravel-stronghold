<?php

namespace Miguilim\LaravelStronghold\Tests;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Miguilim\LaravelStronghold\Models\ConnectedAccount;
use Miguilim\LaravelStronghold\Stronghold;
use PHPUnit\Framework\Attributes\DataProvider;
use SocialiteProviders\Manager\ServiceProvider as SocialiteProvidersServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Telegram\TelegramExtendSocialite;

class TelegramLoginTest extends TestCase
{
    protected const string TOKEN = '123456:fake-bot-token';

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), SocialiteProvidersServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('stronghold.socialite_providers', ['telegram']);
        $app['config']->set('services.telegram', [
            'bot' => 'example_bot',
            'client_id' => null,
            'client_secret' => self::TOKEN,
            'redirect' => '/oauth/telegram/callback',
        ]);

        Event::listen(SocialiteWasCalled::class, [TelegramExtendSocialite::class, 'handle']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        ConnectedAccount::creating(fn (ConnectedAccount $account) => $account->token ??= '');
    }

    public function test_a_telegram_account_is_connected(): void
    {
        $this->actingAs($user = $this->createUser());

        $this->visit($this->signedUrl($this->startLogin()))
            ->assertRedirect('/user/profile')
            ->assertSessionHas('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);

        $this->assertSame('100', $user->getConnectedAccount('telegram')->provider_id);
    }

    public function test_a_guest_logs_in_with_a_connected_account(): void
    {
        $user = $this->createUser();
        $user->connectedAccounts()->create(['provider' => 'telegram', 'provider_id' => '100', 'token' => 'token']);

        $this->visit($this->signedUrl($this->startLogin()))->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_configured_redirect_is_used(): void
    {
        config(['services.telegram.redirect' => 'https://example.com/telegram']);

        $this->assertMatchesRegularExpression('#^https://example\.com/telegram\?state=\w{40}$#', $this->startLogin());
    }

    public function test_a_link_works_only_once(): void
    {
        $this->actingAs($user = $this->createUser());

        $url = $this->signedUrl($this->startLogin());

        $this->visit($url)->assertSessionHas('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);

        $user->connectedAccounts()->delete();

        $this->assertRefused($this->visit($url));
    }

    public function test_a_link_from_another_session_is_refused(): void
    {
        $url = $this->signedUrl($this->startLogin());

        $this->startNewSession();
        $this->actingAs($this->createUser());

        $this->assertRefused($this->visit($url));
    }

    public function test_a_link_from_another_session_is_refused_while_a_login_is_open(): void
    {
        $url = $this->signedUrl($this->startLogin());

        $this->startNewSession();
        $this->actingAs($this->createUser());
        $this->startLogin();

        $this->assertRefused($this->visit($url));
    }

    public function test_a_link_from_another_session_does_not_log_in_a_guest(): void
    {
        $this->createUser()->connectedAccounts()->create(['provider' => 'telegram', 'provider_id' => '100', 'token' => 'token']);

        $url = $this->signedUrl($this->startLogin());

        $this->startNewSession();

        $this->visit($url)->assertRedirect('/login')->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_a_link_without_state_is_refused(): void
    {
        $this->actingAs($this->createUser());
        $this->startLogin();

        $this->assertRefused($this->visit($this->signedUrl('/oauth/telegram/callback')));
    }

    public function test_a_link_older_than_ten_minutes_is_refused(): void
    {
        $this->actingAs($this->createUser());

        $this->assertRefused($this->visit($this->signedUrl($this->startLogin(), ['auth_date' => time() - 660])));
    }

    public function test_a_bad_hash_is_refused(): void
    {
        $this->actingAs($this->createUser());

        $this->assertRefused($this->visit($this->signedUrl($this->startLogin()).'0'));
        $this->assertRefused($this->visit(str_replace('id=100', 'id=101', $this->signedUrl($this->startLogin()))));
    }

    #[DataProvider('arrayParameters')]
    public function test_array_parameters_are_refused(string $parameter): void
    {
        $this->actingAs($this->createUser());

        $url = $this->signedUrl($this->startLogin());

        $this->assertRefused($this->visit(preg_replace("/([?&]){$parameter}=/", "$1{$parameter}[]=", $url)));
    }

    public static function arrayParameters(): array
    {
        return [['state'], ['auth_date'], ['id'], ['first_name'], ['hash']];
    }

    protected function visit(string $url): TestResponse
    {
        Socialite::forgetDrivers();

        return $this->get($url);
    }

    protected function startLogin(): string
    {
        preg_match('/data-auth-url="([^"]*)"/', $this->visit('/oauth/telegram')->assertOk()->getContent(), $matches);

        return html_entity_decode($matches[1]);
    }

    protected function startNewSession(): void
    {
        $this->flushSession();

        Auth::forgetGuards();
    }

    protected function signedUrl(string $url, array $data = []): string
    {
        $data += ['id' => 100, 'first_name' => 'Test', 'username' => 'test', 'auth_date' => time()];

        ksort($data);

        $data['hash'] = hash_hmac(
            'sha256',
            implode("\n", array_map(fn ($key) => "{$key}={$data[$key]}", array_keys($data))),
            hash('sha256', self::TOKEN, true)
        );

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($data);
    }

    protected function assertRefused(TestResponse $response): void
    {
        $response->assertRedirect('/login')->assertSessionHas('error');

        $this->assertSame(0, ConnectedAccount::query()->count());
    }
}
