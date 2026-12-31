<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Miguilim\LaravelStronghold\Stronghold;

class ProfilePhotoTest extends TestCase
{
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->app->instance(UpdatesUserProfileInformation::class, new class implements UpdatesUserProfileInformation
        {
            public function update(User $user, array $input): void
            {
                $user->updateProfilePhoto($input['photo']);

                $user->forceFill(['name' => $input['name']])->save();
            }
        });

        $this->user = $this->createUser();
    }

    protected function tearDown(): void
    {
        Stronghold::$checkProfilePhotoCallback = null;

        parent::tearDown();
    }

    public function test_a_photo_is_saved_without_a_check(): void
    {
        $this->updatePhoto()->assertSessionHas('status', Fortify::PROFILE_INFORMATION_UPDATED);

        $this->assertStoredPhoto($this->user->fresh()->profile_photo_path);
    }

    public function test_a_refused_photo_keeps_the_current_one(): void
    {
        $this->user->updateProfilePhoto(UploadedFile::fake()->image('current.png'));

        $current = $this->user->profile_photo_path;

        Stronghold::checkProfilePhotosUsing(fn () => false);

        $this->updatePhoto()->assertSessionHasErrorsIn('updateProfileInformation', 'photo');

        $this->assertSame($current, $this->user->fresh()->profile_photo_path);
        $this->assertSame('User', $this->user->fresh()->name);
        $this->assertStoredPhoto($current);
    }

    public function test_an_accepted_photo_replaces_the_current_one(): void
    {
        $this->user->updateProfilePhoto(UploadedFile::fake()->image('current.png'));

        $current = $this->user->profile_photo_path;

        Stronghold::checkProfilePhotosUsing(fn () => true);

        $this->updatePhoto()->assertSessionHasNoErrors();

        $this->assertNotSame($current, $this->user->fresh()->profile_photo_path);
        $this->assertStoredPhoto($this->user->fresh()->profile_photo_path);
    }

    public function test_the_original_photo_and_the_user_are_checked(): void
    {
        $photo = UploadedFile::fake()->image('photo.png', 600, 400);
        $original = $photo->getContent();

        Stronghold::checkProfilePhotosUsing(function (UploadedFile $photo, Authenticatable $user) use (&$checked) {
            $checked = [$photo->get(), $user->getAuthIdentifier()];

            return true;
        });

        $this->updatePhoto($photo)->assertSessionHasNoErrors();

        $this->assertSame([$original, $this->user->id], $checked);
    }

    public function test_a_sign_up_with_a_refused_photo_uses_the_default_one(): void
    {
        Http::fake(['*' => Http::response(UploadedFile::fake()->image('avatar.png')->getContent())]);

        Socialite::fake('github', (new SocialiteUser)->map([
            'id' => '100',
            'name' => 'New User',
            'email' => 'new@example.com',
            'avatar' => 'https://example.com/avatar.png',
        ])->setToken('token'));

        Stronghold::checkProfilePhotosUsing(function () use (&$checked) {
            $checked = true;

            return false;
        });

        $this->get('/oauth/github/callback')->assertRedirect('/home');

        $user = User::query()->where('email', 'new@example.com')->sole();

        $this->assertTrue($checked);
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->profile_photo_path);
        $this->assertStringContainsString('gravatar.com', $user->profile_photo_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    protected function updatePhoto(?UploadedFile $photo = null): TestResponse
    {
        return $this->actingAs($this->user)->put('/user/profile-information', [
            'name' => 'New Name',
            'photo' => $photo ?? UploadedFile::fake()->image('photo.png'),
        ]);
    }

    protected function assertStoredPhoto(string $path): void
    {
        $this->assertSame([$path], Storage::disk('public')->allFiles());
        $this->assertSame([256, 256], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2));
    }
}
