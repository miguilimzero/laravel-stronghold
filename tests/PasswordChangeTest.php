<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Fortify;

class PasswordChangeTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);

        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Route::get('/account', fn () => 'ok')->middleware(['web', 'auth']);

        $this->user = $this->createUser();
        $this->user->forceFill(['remember_token' => 'old-token'])->save();
    }

    public function test_an_update_keeps_only_the_current_session(): void
    {
        $current = $this->createSession($this->user);
        $other = $this->createSession($this->user);
        $another = $this->createSession($this->createUser('another@example.com'));

        $this->updatePassword($current)->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        $this->assertSessions([$current, $another]);

        $this->visitWithSession($current)->assertOk();
        $this->visitWithSession($another)->assertOk();
        $this->visitWithSession($other)->assertRedirect('/login');
    }

    public function test_an_update_changes_the_remember_token(): void
    {
        $this->updatePassword($this->createSession($this->user));

        $this->assertNotSame('old-token', $this->user->fresh()->remember_token);
        $this->assertSame(60, strlen($this->user->fresh()->remember_token));
    }

    public function test_an_update_without_a_remember_token_column_name(): void
    {
        $user = (new class extends User
        {
            protected $table = 'users';

            protected $rememberTokenName = '';
        })->find($this->user->id);

        event(new PasswordUpdatedViaController($user));

        $this->assertSame('old-token', $this->user->fresh()->remember_token);
    }

    public function test_a_rejected_update_changes_nothing(): void
    {
        $sessions = [$this->createSession($this->user), $this->createSession($this->user)];

        $this->updatePassword($sessions[0], 'wrong-password')->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->assertSessions($sessions);
        $this->assertSame('old-token', $this->user->fresh()->remember_token);
    }

    public function test_a_reset_removes_all_sessions(): void
    {
        $this->createSession($this->user);
        $this->createSession($this->user);
        $another = $this->createSession($this->createUser('another@example.com'));

        $this->post('/reset-password', [
            'token' => Password::createToken($this->user),
            'email' => $this->user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors()->assertRedirect('/login');

        $this->assertSessions([$another]);
    }

    public function test_a_reset_outside_a_request_removes_all_sessions(): void
    {
        $this->createSession($this->user);

        event(new PasswordReset($this->user));

        $this->assertSessions([]);
    }

    public function test_sessions_are_kept_when_turned_off(): void
    {
        config(['stronghold.logout_sessions_on_password_change' => false]);

        $sessions = [$this->createSession($this->user), $this->createSession($this->user)];

        $this->updatePassword($sessions[0])->assertSessionHasNoErrors();

        event(new PasswordReset($this->user));

        $this->assertSessions($sessions);
        $this->assertSame('old-token', $this->user->fresh()->remember_token);
    }

    public function test_it_is_on_when_the_option_is_missing(): void
    {
        config(['stronghold' => Arr::except(config('stronghold'), 'logout_sessions_on_password_change')]);

        $current = $this->createSession($this->user);
        $this->createSession($this->user);

        $this->updatePassword($current);

        $this->assertSessions([$current]);
    }

    public function test_sessions_are_untouched_with_another_driver(): void
    {
        config(['session.driver' => 'array']);

        $session = $this->createSession($this->user);

        $this->actingAs($this->user);
        $this->updatePassword($session)->assertSessionHas('status', Fortify::PASSWORD_UPDATED);

        event(new PasswordReset($this->user));

        $this->assertSessions([$session]);
    }

    public function test_other_browser_sessions_can_be_logged_out(): void
    {
        $current = $this->createSession($this->user);
        $this->createSession($this->user);

        $this->withCookie(config('session.cookie'), $current)
            ->delete('/user/other-browser-sessions', ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertSessions([$current]);
    }

    protected function createSession(User $user): string
    {
        DB::table('sessions')->insert([
            'id' => $id = Str::random(40),
            'user_id' => $user->id,
            'payload' => base64_encode(serialize([Auth::guard('web')->getName() => $user->id])),
            'last_activity' => time(),
        ]);

        return $id;
    }

    protected function updatePassword(string $session, string $currentPassword = 'password'): TestResponse
    {
        return $this->withCookie(config('session.cookie'), $session)->put('/user/password', [
            'current_password' => $currentPassword,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);
    }

    protected function visitWithSession(string $session): TestResponse
    {
        session()->flush();

        Auth::forgetGuards();

        return $this->withCookie(config('session.cookie'), $session)->get('/account');
    }

    protected function assertSessions(array $sessions): void
    {
        $this->assertEqualsCanonicalizing(
            $sessions,
            DB::table('sessions')->whereNotNull('user_id')->pluck('id')->all()
        );
    }
}
