<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Miguilim\LaravelStronghold\Notifications\EmailChanged;
use Miguilim\LaravelStronghold\Notifications\NewLocationConfirmation;
use Miguilim\LaravelStronghold\Notifications\PasswordChanged;
use Miguilim\LaravelStronghold\Notifications\PasswordSet;
use Miguilim\LaravelStronghold\Notifications\SignInDetected;
use Miguilim\LaravelStronghold\Notifications\SocialAccountConnected;
use Miguilim\LaravelStronghold\Notifications\TwoFactorDisabled;
use Miguilim\LaravelStronghold\Stronghold;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

class QueuedNotificationsTest extends TestCase
{
    protected const string USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0';

    protected User $user;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('fortify.limiters', ['login' => null, 'two-factor' => null]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);

        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);

        $this->user = $this->createUser();
    }

    protected function tearDown(): void
    {
        Stronghold::$detectNewLocationCallback = null;

        parent::tearDown();
    }

    public function test_a_failed_email_does_not_break_a_password_change(): void
    {
        $this->failEmails();

        $this->updatePassword()->assertRedirect()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password));
        $this->assertReportedFailures(1);
    }

    public function test_a_failed_email_does_not_break_an_email_change(): void
    {
        $this->failEmails();

        $this->updateEmail()->assertRedirect()->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertSame('new-address@example.com', $this->user->fresh()->email);
        $this->assertReportedFailures(1);
    }

    public function test_a_failed_email_does_not_break_turning_off_two_factor_authentication(): void
    {
        $this->failEmails();
        $this->user->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($this->user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/user/two-factor-authentication')
            ->assertRedirect()
            ->assertSessionHas('status', Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED);

        $this->assertNull($this->user->fresh()->two_factor_secret);
        $this->assertReportedFailures(1);
    }

    public function test_a_failed_email_does_not_break_setting_a_first_password(): void
    {
        $this->failEmails();
        $this->user->forceFill(['password' => null])->save();

        $this->actingAs($this->user)->put('/user/set-password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect()->assertSessionHas('status', Stronghold::PASSWORD_SET);

        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password));
        $this->assertReportedFailures(1);
    }

    public function test_a_failed_email_does_not_break_connecting_a_social_account(): void
    {
        $this->failEmails();
        Socialite::fake('github', (new SocialiteUser)->map(['id' => '100'])->setToken('token'));

        $this->actingAs($this->user)->get('/oauth/github/callback')
            ->assertRedirect('/user/profile')
            ->assertSessionHas('status', Stronghold::SOCIALITE_ACCOUNT_CONNECTED);

        $this->assertNotNull($this->user->getConnectedAccount('github'));
        $this->assertReportedFailures(1);
    }

    public function test_a_failed_email_does_not_break_a_sign_in(): void
    {
        $this->failEmails();
        Stronghold::detectNewLocationUsing(fn () => false);

        $this->login()->assertRedirect('/home');

        $this->assertAuthenticatedAs($this->user);
        $this->assertReportedFailures(1);
    }

    public function test_a_failed_email_does_not_break_a_new_location_login(): void
    {
        $this->failEmails();

        $this->login()->assertRedirect('/confirm-location')->assertSessionHas('login.confirmation.code');

        $this->assertGuest();
        $this->assertReportedFailures(1);

        $this->post('/confirm-location', ['code' => session('login.confirmation.code')])->assertRedirect('/home');

        $this->assertAuthenticatedAs($this->user);
        $this->assertReportedFailures(2);
    }

    public function test_the_email_is_sent_instantly_on_the_sync_connection(): void
    {
        config(['queue.default' => 'sync']);

        Event::listen(RequestHandled::class, function () use (&$sentBeforeTheResponse) {
            $sentBeforeTheResponse = $this->mails()->count();
        });

        $this->updatePassword()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertSame(1, $sentBeforeTheResponse);
        $this->assertCount(1, $this->mails());
    }

    public function test_the_default_connection_is_used_by_default(): void
    {
        config(['queue.default' => 'database']);

        $this->updatePassword()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertCount(0, $this->mails());
    }

    public function test_the_deferred_email_is_sent_after_the_response(): void
    {
        config(['stronghold.notifications_connection' => 'deferred']);

        Event::listen(RequestHandled::class, function () use (&$sentBeforeTheResponse) {
            $sentBeforeTheResponse = $this->mails()->count();
        });

        $this->updatePassword()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertSame(0, $sentBeforeTheResponse);
        $this->assertCount(1, $this->mails());
    }

    public function test_the_connection_of_every_notification_can_be_configured(): void
    {
        $this->assertConnections(null);

        config(['stronghold.notifications_connection' => 'database']);
        $this->assertConnections('database');

        config(['stronghold' => Arr::except(config('stronghold'), 'notifications_connection')]);
        $this->assertConnections(null);
    }

    public function test_every_notification_keeps_the_request_details_when_serialized(): void
    {
        $this->travelTo('2026-03-04 05:06:07');

        $notifications = $this->notifications($this->createRequest());
        $expected = array_map($this->render(...), $notifications);

        $this->app->instance('request', Request::create('/', server: ['HTTP_USER_AGENT' => 'curl/8.0', 'REMOTE_ADDR' => '10.0.0.1']));
        $this->travel(1)->days();

        foreach ($notifications as $key => $notification) {
            $html = $this->render(unserialize(serialize($notification)));

            $this->assertSame($expected[$key], $html);
            $this->assertStringContainsString('203.0.113.7', $html);
            $this->assertStringContainsString('Firefox 140', $html);
            $this->assertStringContainsString('2026-03-04 05:06:07', $html);
        }
    }

    public function test_the_confirmation_code_is_encrypted_on_the_queue(): void
    {
        config(['stronghold.notifications_connection' => 'database']);

        $this->user->notify(new NewLocationConfirmation($this->createRequest(), 'SECRET-CODE'));

        $payload = DB::table('jobs')->sole()->payload;

        $this->assertStringContainsString('NewLocationConfirmation', $payload);
        $this->assertStringNotContainsString('SECRET-CODE', $payload);

        $this->work();

        $this->assertStringContainsString('SECRET-CODE', $this->mails()->sole()->getOriginalMessage()->getTextBody());
    }

    public function test_a_worker_sends_the_email(): void
    {
        config(['stronghold.notifications_connection' => 'database']);

        $this->travelTo('2026-03-04 05:06:07');

        $this->updateEmail()->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertCount(0, $this->mails());

        $this->travel(1)->days();
        $this->work();

        $mail = $this->mails()->sole()->getOriginalMessage();

        $this->assertSame('user@example.com', $mail->getTo()[0]->getAddress());
        $this->assertSame('Your Email Was Changed', $mail->getSubject());
        $this->assertStringContainsString('Firefox 140', $mail->getTextBody());
        $this->assertStringContainsString('127.0.0.1', $mail->getTextBody());
        $this->assertStringContainsString('2026-03-04 05:06:07', $mail->getTextBody());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    protected function failEmails(): void
    {
        config(['stronghold.notifications_connection' => 'deferred']);

        Mail::extend('failing', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('The mail server is down.');
            }

            public function __toString(): string
            {
                return 'failing';
            }
        });

        config(['mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing']);

        Exceptions::fake();
    }

    protected function assertReportedFailures(int $count): void
    {
        Exceptions::assertReported(TransportException::class);
        Exceptions::assertReportedCount($count);
    }

    protected function updatePassword(): TestResponse
    {
        return $this->actingAs($this->user)->put('/user/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);
    }

    protected function updateEmail(): TestResponse
    {
        return $this->actingAs($this->user)->put('/user/profile-information', [
            'name' => 'User',
            'email' => 'new-address@example.com',
        ], ['User-Agent' => self::USER_AGENT]);
    }

    protected function login(): TestResponse
    {
        return $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    }

    protected function createRequest(): Request
    {
        return Request::create('/', server: ['HTTP_USER_AGENT' => self::USER_AGENT, 'REMOTE_ADDR' => '203.0.113.7']);
    }

    protected function notifications(Request $request): array
    {
        return [
            new EmailChanged($request),
            new NewLocationConfirmation($request, 'ABC123'),
            new PasswordChanged($request),
            new PasswordSet($request),
            new SignInDetected($request),
            new SocialAccountConnected($request, 'github'),
            new TwoFactorDisabled($request),
        ];
    }

    protected function assertConnections(?string $connection): void
    {
        foreach ($this->notifications($this->createRequest()) as $notification) {
            $this->assertSame($connection, $notification->connection, $notification::class);
        }
    }

    protected function render(object $notification): string
    {
        return (string) $notification->toMail($this->user)->render();
    }

    protected function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
    }

    protected function mails(): Collection
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }
}
