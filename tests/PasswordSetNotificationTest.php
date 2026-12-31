<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Miguilim\LaravelStronghold\Stronghold;

class PasswordSetNotificationTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);

        $this->user = $this->createUser();
        $this->user->forceFill(['password' => null])->save();
    }

    public function test_the_user_is_notified_once_and_not_about_a_change(): void
    {
        $this->setPassword()->assertSessionHas('status', Stronghold::PASSWORD_SET);

        $this->assertCount(1, $this->mails());

        $mail = $this->mails()->first()->getOriginalMessage();

        $this->assertSame('user@example.com', $mail->getTo()[0]->getAddress());
        $this->assertSame('A Password Was Set', $mail->getSubject());
        $this->assertStringContainsString('Firefox 140', $mail->getTextBody());
        $this->assertStringContainsString('127.0.0.1', $mail->getTextBody());
        $this->assertStringContainsString(route('password.request'), $mail->getTextBody());
    }

    public function test_nothing_is_sent_when_the_user_already_has_a_password(): void
    {
        $this->user->forceFill(['password' => 'password'])->save();

        $this->setPassword()->assertForbidden();

        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_validation_fails(): void
    {
        $this->setPassword('another-password')->assertSessionHasErrorsIn('setPassword', 'password');

        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_the_feature_is_disabled(): void
    {
        config(['stronghold.features' => array_diff(config('stronghold.features'), ['password-set-notification'])]);

        $this->setPassword()->assertSessionHas('status', Stronghold::PASSWORD_SET);

        $this->assertCount(0, $this->mails());
    }

    protected function setPassword(string $confirmation = 'new-password'): TestResponse
    {
        return $this->actingAs($this->user)->put('/user/set-password', [
            'password' => 'new-password',
            'password_confirmation' => $confirmation,
        ], ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0']);
    }

    protected function mails(): Collection
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }
}
