<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\Mailer\Exception\TransportException;

use function Illuminate\Support\defer;

class PasswordChangedNotificationTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);

        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        $this->user = $this->createUser();
    }

    public function test_the_user_is_notified_once_on_update(): void
    {
        $this->updatePassword()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertCount(1, $this->mails());

        $mail = $this->mails()->first()->getOriginalMessage();

        $this->assertSame('user@example.com', $mail->getTo()[0]->getAddress());
        $this->assertSame('Your Password Was Changed', $mail->getSubject());
        $this->assertStringContainsString('Firefox 140', $mail->getTextBody());
        $this->assertStringContainsString('127.0.0.1', $mail->getTextBody());
        $this->assertStringContainsString(route('password.request'), $mail->getTextBody());
    }

    public function test_the_user_is_notified_once_on_reset(): void
    {
        $this->resetPassword()->assertSessionHasNoErrors()->assertRedirect('/login');

        $this->assertCount(1, $this->mails());
    }

    public function test_the_user_is_notified_without_a_user_agent(): void
    {
        $this->freezeTime();
        $date = now()->toDateTimeString();

        request()->headers->remove('User-Agent');

        event(new PasswordReset($this->user));

        $this->travel(1)->hours();
        defer()->invoke();

        $this->assertCount(1, $this->mails());
        $this->assertStringContainsString($date, $this->mails()->first()->getOriginalMessage()->getTextBody());
    }

    public function test_the_user_is_not_notified_when_the_current_password_is_wrong(): void
    {
        $this->updatePassword('wrong-password')->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->assertCount(0, $this->mails());
    }

    public function test_the_user_is_not_notified_when_the_feature_is_disabled(): void
    {
        config(['stronghold.features' => ['sign-in-notification', 'connected-account-notification', 'socialite']]);

        $this->updatePassword()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        event(new PasswordReset($this->user));

        defer()->invoke();

        $this->assertCount(0, $this->mails());
    }

    public function test_an_update_succeeds_when_the_mail_fails(): void
    {
        $this->failMails();

        $this->updatePassword()->assertRedirect()->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password));
    }

    public function test_a_reset_succeeds_when_the_mail_fails(): void
    {
        $this->failMails();

        $this->resetPassword()->assertSessionHasNoErrors()->assertRedirect('/login');

        $this->assertTrue(Hash::check('new-password', $this->user->fresh()->password));
    }

    public function test_the_new_password_is_not_reported_when_the_mail_fails(): void
    {
        $this->failMails();

        Exceptions::fake();

        $ignoreArgs = ini_set('zend.exception_ignore_args', '0');

        $this->resetPassword()->assertRedirect('/login');

        ini_set('zend.exception_ignore_args', $ignoreArgs);

        Exceptions::assertReported(fn (TransportException $e) => ! str_contains((string) $e, 'new-password'));
    }

    protected function updatePassword(string $currentPassword = 'password'): TestResponse
    {
        return $this->actingAs($this->user)->put('/user/password', [
            'current_password' => $currentPassword,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ], ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0']);
    }

    protected function resetPassword(): TestResponse
    {
        return $this->post('/reset-password', [
            'token' => Password::createToken($this->user),
            'email' => $this->user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);
    }

    protected function failMails(): void
    {
        Event::listen(MessageSending::class, fn () => throw new TransportException('Connection refused'));
    }

    protected function mails(): Collection
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }
}
