<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;

class EmailChangedNotificationTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);

        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);

        $this->user = $this->createUser();
    }

    public function test_the_old_address_is_notified_once(): void
    {
        $this->updateEmail('new-address@example.com')->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertCount(1, $this->mails());

        $mail = $this->mails()->first()->getOriginalMessage();

        $this->assertCount(1, $mail->getTo());
        $this->assertSame('user@example.com', $mail->getTo()[0]->getAddress());
        $this->assertSame([], $mail->getCc());
        $this->assertSame([], $mail->getBcc());
        $this->assertSame('Your Email Was Changed', $mail->getSubject());
        $this->assertStringContainsString('Firefox 140', $mail->getTextBody());
        $this->assertStringContainsString('127.0.0.1', $mail->getTextBody());
        $this->assertStringContainsString(url('/'), $mail->getTextBody());

        foreach ([$mail->getSubject(), $mail->getTextBody(), $mail->getHtmlBody()] as $content) {
            $this->assertStringNotContainsString('new-address', $content);
        }
    }

    public function test_nothing_is_sent_when_the_email_is_the_same(): void
    {
        $this->updateEmail('user@example.com')->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_only_the_letter_case_changes(): void
    {
        config(['fortify.lowercase_usernames' => true]);

        $this->user->forceFill(['email' => 'User@example.com'])->save();

        $this->updateEmail('User@example.com')->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertSame('user@example.com', $this->user->fresh()->email);
        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_the_email_is_invalid(): void
    {
        $this->updateEmail('not-an-email')->assertSessionHasErrorsIn('updateProfileInformation', 'email');

        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_the_email_is_taken(): void
    {
        $this->createUser('taken@example.com');

        $this->updateEmail('taken@example.com')->assertSessionHasErrorsIn('updateProfileInformation', 'email');

        $this->assertCount(0, $this->mails());
    }

    public function test_nothing_is_sent_when_the_first_email_is_added(): void
    {
        Notification::fake();

        $this->user->forceFill(['email' => null])->save();

        $this->updateEmail('new-address@example.com')->assertSessionHasNoErrors();

        $this->assertSame('new-address@example.com', $this->user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_nothing_is_sent_when_the_feature_is_disabled(): void
    {
        config(['stronghold.features' => array_diff(config('stronghold.features'), ['email-changed-notification'])]);

        $this->updateEmail('new-address@example.com')->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertCount(0, $this->mails());
    }

    protected function updateEmail(string $email): TestResponse
    {
        return $this->actingAs($this->user)->put('/user/profile-information', [
            'name' => 'User',
            'email' => $email,
        ], ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0']);
    }

    protected function mails(): Collection
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }
}
