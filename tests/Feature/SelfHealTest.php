<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Tests\Fixtures\ForgetfulPermissionsSeeder;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * A seeder that deletes what it does not list must not take the guide away:
 * after db:seed the guide permissions, and who held them, are back.
 */
class SelfHealTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_permissions_and_who_held_them_come_back_after_a_seeder_deletes_them(): void
    {
        $this->likeTheCommandLine();
        $staff = Role::create(['name' => 'Staff', 'guard_name' => 'web']);
        $staff->givePermissionTo('view_guide');
        $writer = $this->userWithPermissions(['update_guide']);

        $this->artisan('db:seed', ['--class' => ForgetfulPermissionsSeeder::class, '--force' => true])->assertSuccessful();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue(app(Permissions::class)->present());
        $this->assertTrue($staff->fresh()->hasPermissionTo('view_guide'));
        $this->assertTrue($writer->fresh()->hasPermissionTo('update_guide'));
        $this->assertSame(1, DB::table('modules')->where('slug', 'guide_management')->count());
    }

    public function test_turning_self_heal_off_leaves_the_seeder_alone(): void
    {
        $this->likeTheCommandLine();
        config(['guide.access.self_heal' => false]);

        $this->artisan('db:seed', ['--class' => ForgetfulPermissionsSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertFalse(app(Permissions::class)->present());
    }

    /** Laravel only sends command events outside tests (php artisan ...); send them here too. */
    private function likeTheCommandLine(): void
    {
        $kernel = $this->app->make(Kernel::class);
        $kernel->rerouteSymfonyCommandEvents();
        $kernel->setArtisan(null);
    }
}
