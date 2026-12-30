<?php

namespace Miguilim\LaravelStronghold\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Socialite\SocialiteServiceProvider;
use Miguilim\LaravelStronghold\StrongholdServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

use function Orchestra\Testbench\load_migration_paths;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [
            FortifyServiceProvider::class,
            SocialiteServiceProvider::class,
            StrongholdServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('stronghold', require __DIR__.'/../config/stronghold.php');
    }

    protected function defineDatabaseMigrations(): void
    {
        load_migration_paths($this->app, [
            __DIR__.'/migrations',
            __DIR__.'/../database/migrations',
        ]);
    }

    protected function createUser(string $email = 'user@example.com'): User
    {
        return User::query()->create([
            'name' => 'User',
            'email' => $email,
            'password' => 'password',
        ]);
    }
}
