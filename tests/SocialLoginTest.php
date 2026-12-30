<?php

namespace Miguilim\LaravelStronghold\Tests;

use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

class SocialLoginTest extends TestCase
{
    public function test_a_connected_account_logs_in(): void
    {
        $user = $this->createUser();
        $user->connectedAccounts()->create(['provider' => 'github', 'provider_id' => '100', 'token' => 'token']);

        Socialite::fake('github', (new SocialiteUser)->map(['id' => '100']));

        $this->get('/oauth/github/callback')->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
    }
}
