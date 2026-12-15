<?php

namespace Cheezious\Guide\Tests;

use Cheezious\Guide\GuideServiceProvider;
use Cheezious\Guide\Tests\Fixtures\User;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\PermissionServiceProvider;

/**
 * A small app shaped like the Cheezious projects: spatie roles with an
 * is_admin flag, permissions grouped in modules, an activity_logs table,
 * an admin layout and a log in page.
 */
abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [PermissionServiceProvider::class, GuideServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('view.paths', [__DIR__.'/Fixtures/views']);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('filesystems.default', 'local');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    protected function defineRoutes($router): void
    {
        Route::middleware('web')->group(function () {
            Route::get('/login', fn () => view('auth.login'))->name('login');
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Permissions an app would have, used in "Who can see this" tests
        foreach (['view_user', 'view_folder', 'upload_file', 'view_activity_log', 'manage_folder_access', 'manage_folder_quota'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function userWithPermissions(array $permissions): User
    {
        $user = User::create(['name' => 'Reader '.uniqid(), 'email' => uniqid().'@example.test', 'password' => 'x']);
        $user->givePermissionTo($permissions);
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    protected function plainUser(): User
    {
        return User::create(['name' => 'Someone '.uniqid(), 'email' => uniqid().'@example.test', 'password' => 'x']);
    }

    protected function superAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'], ['is_admin' => true]);
        $user = $this->plainUser();
        $user->assignRole($role);

        return $user;
    }
}
