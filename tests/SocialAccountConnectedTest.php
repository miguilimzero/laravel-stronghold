<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Miguilim\LaravelStronghold\Notifications\SocialAccountConnected;
use Miguilim\LaravelStronghold\Stronghold;
use Symfony\Component\Mailer\Exception\TransportException;

class SocialAccountConnectedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        Socialite::fake('github', (new SocialiteUser)->map([
            'id' => '100',
            'name' => 'New User',
            'email' => 'new@example.com',
        ])->setToken('token'));
    }

    public function test_the_user_is_notified_when_an_account_is_connected(): void
    {
        $this->actingAs($user = $this->createUser());

        $this->get('/oauth/github/callback', ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0'])
            ->assertSessionHas('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);

        Notification::assertSentToTimes($user, SocialAccountConnected::class, 1);
        Notification::assertSentTo($user, function (SocialAccountConnected $notification) use ($user) {
            $mail = $notification->toMail($user);
            $text = implode("\n", $mail->introLines);

            $this->assertStringContainsString('Github', $text);
            $this->assertStringContainsString('Firefox 140', $text);
            $this->assertStringContainsString('127.0.0.1', $text);
            $this->assertStringContainsString((string) now()->year, $text);
            $this->assertSame(route('profile.show'), $mail->actionUrl);

            return true;
        });
    }

    public function test_an_account_is_connected_when_the_mail_fails(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Connection refused'));

        $this->actingAs($user = $this->createUser());

        $this->get('/oauth/github/callback')
            ->assertRedirect('/user/profile')
            ->assertSessionHas('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);

        $this->assertNotNull($user->getConnectedAccount('github'));
    }

    public function test_the_user_is_not_notified_when_the_feature_is_disabled(): void
    {
        config(['stronghold.features' => ['sign-in-notification', 'socialite']]);

        $this->actingAs($user = $this->createUser());

        $this->get('/oauth/github/callback')->assertSessionHas('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);

        $this->assertNotNull($user->getConnectedAccount('github'));
        Notification::assertNothingSent();
    }

    public function test_the_user_is_not_notified_when_the_account_is_not_connected(): void
    {
        $this->createUser('other@example.com')->connectedAccounts()
            ->create(['provider' => 'github', 'provider_id' => '100', 'token' => 'token']);

        $this->actingAs($this->createUser());

        $this->get('/oauth/github/callback')->assertSessionHas('error');

        Notification::assertNothingSent();
    }

    public function test_the_user_is_not_notified_on_login(): void
    {
        $user = $this->createUser();
        $user->connectedAccounts()->create(['provider' => 'github', 'provider_id' => '100', 'token' => 'token']);

        $this->get('/oauth/github/callback')->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        Notification::assertNothingSent();
    }

    public function test_the_user_is_not_notified_on_sign_up(): void
    {
        $this->get('/oauth/github/callback')->assertRedirect('/home');

        $this->assertAuthenticatedAs(User::query()->where('email', 'new@example.com')->sole());
        Notification::assertNothingSent();
    }
}
