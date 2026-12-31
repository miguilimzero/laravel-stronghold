<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorDisabledNotificationTest extends TestCase
{
    protected User $user;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('fortify.features', [
            Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => false]),
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);

        $this->user = $this->createUser();
    }

    public function test_the_user_is_notified_once_when_it_is_turned_off(): void
    {
        $this->enable();
        $this->confirm();

        $this->disable()->assertSessionHas('status', Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED);

        $this->assertCount(1, $this->mails());

        $mail = $this->mails()->first()->getOriginalMessage();

        $this->assertSame('user@example.com', $mail->getTo()[0]->getAddress());
        $this->assertSame('Two Factor Authentication Was Turned Off', $mail->getSubject());
        $this->assertStringContainsString('Firefox 140', $mail->getTextBody());
        $this->assertStringContainsString('127.0.0.1', $mail->getTextBody());
        $this->assertStringContainsString(route('profile.show'), $mail->getTextBody());
    }

    public function test_nothing_is_sent_when_an_unconfirmed_setup_is_cancelled(): void
    {
        $this->enable();

        $this->disable()->assertSessionHas('status', Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED);

        $this->assertNull($this->user->fresh()->two_factor_secret);
        $this->assertCount(0, $this->mails());
    }

    public function test_the_user_is_notified_once_without_confirmation(): void
    {
        config(['fortify-options.two-factor-authentication.confirm' => false]);

        $this->enable();

        $this->disable()->assertSessionHas('status', Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED);

        $this->assertCount(1, $this->mails());
    }

    public function test_nothing_is_sent_when_it_was_never_on(): void
    {
        $this->disable()->assertSessionHasNoErrors();

        config(['fortify-options.two-factor-authentication.confirm' => false]);

        $this->disable()->assertSessionHasNoErrors();

        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_the_feature_is_disabled(): void
    {
        config(['stronghold.features' => array_diff(config('stronghold.features'), ['two-factor-disabled-notification'])]);

        $this->enable();
        $this->confirm();

        $this->disable()->assertSessionHas('status', Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED);

        $this->assertCount(0, $this->mails());
    }

    protected function enable(): void
    {
        $this->actingAs($this->user->fresh())->post('/user/two-factor-authentication')->assertSessionHasNoErrors();

        $this->assertNotNull($this->user->fresh()->two_factor_secret);
    }

    protected function confirm(): void
    {
        $secret = Fortify::currentEncrypter()->decrypt($this->user->fresh()->two_factor_secret);

        $this->actingAs($this->user->fresh())->post('/user/confirmed-two-factor-authentication', [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($this->user->fresh()->two_factor_confirmed_at);
    }

    protected function disable(): TestResponse
    {
        return $this->actingAs($this->user->fresh())->delete('/user/two-factor-authentication', [], [
            'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
        ]);
    }

    protected function mails(): Collection
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }
}
