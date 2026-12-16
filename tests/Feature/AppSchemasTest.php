<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Models\GuideSetting;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Support\UserColumn;
use Cheezious\Guide\Tests\Fixtures\ForgetfulPermissionsSeeder;
use Cheezious\Guide\Tests\Fixtures\UuidPerson;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Apps keep permissions and logs in their own shapes: modules in a tree,
 * required columns the guide does not know, strict log columns, seeders that
 * create roles after the guide's migration ran.
 */
class AppSchemasTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_guide_module_goes_under_a_parent_where_the_app_nests_modules(): void
    {
        $this->useTreeModules();
        $people = $this->module('People', 'people', null, 1);
        $employees = $this->module('Employees', 'employees', $people, 1);
        DB::table('permissions')->where('name', 'view_user')->update(['module_id' => $employees]);
        // Another module already has the guide's name (names are unique here)
        $this->module('Guide Management', 'reports_guide', $people, 2);

        app(Permissions::class)->sync();
        app(Permissions::class)->sync();

        $parent = DB::table('tree_modules')->where('slug', 'guide')->first();
        $guide = DB::table('tree_modules')->where('slug', 'guide_management')->first();
        $this->assertNull($parent->parent_id);
        $this->assertSame(2, (int) $parent->sort_order, 'after the last top level module');
        $this->assertSame((int) $parent->id, (int) $guide->parent_id);
        $this->assertSame('Guide Management (guide_management)', $guide->name);
        $this->assertSame('Guide Management (guide_management)', $guide->display_name, 'required column filled');
        $this->assertSame('bi-book', $guide->icon);
        $this->assertTrue((bool) $guide->is_enabled);
        $this->assertSame(5, DB::table('permissions')->where('module_id', $guide->id)->count());
        $this->assertSame(5, DB::table('tree_modules')->count(), 'three app modules, the guide and its parent; syncing again adds nothing');

        $groups = array_column(app(Permissions::class)->catalog(), 'module');
        $this->assertContains('Guide › Guide Management (guide_management)', $groups);
        $this->assertSame($groups, array_values(array_unique($groups)));
    }

    public function test_flat_apps_stay_flat_and_the_parent_can_be_chosen(): void
    {
        $this->useTreeModules();
        $people = $this->module('People', 'people', null, 1);
        DB::table('permissions')->where('name', 'view_user')->update(['module_id' => $people]);

        app(Permissions::class)->sync();
        $this->assertNull(DB::table('tree_modules')->where('slug', 'guide_management')->value('parent_id'), 'no nested permissions: top level');
        $this->assertFalse(DB::table('tree_modules')->where('slug', 'guide')->exists());

        // An existing module moves under the parent the app names
        config(['guide.access.module.parent' => 'people']);
        app(Permissions::class)->sync();
        $this->assertSame($people, (int) DB::table('tree_modules')->where('slug', 'guide_management')->value('parent_id'));
    }

    public function test_activity_fits_strict_log_columns(): void
    {
        config(['guide.activity_log.table' => 'strict_logs']);

        app(ActivityLog::class)->record('guide_settings_updated', new GuideSetting(['key' => 'history']), str_repeat('x', 300));

        $row = DB::table('strict_logs')->first();
        $this->assertSame(255, mb_strlen($row->message));
        $this->assertSame('Guide history', $row->label);
        $this->assertSame(0, (int) $row->model_id);
        $this->assertSame('Guide history', $row->severity);
    }

    public function test_only_the_outermost_watched_command_restores_even_when_it_fails(): void
    {
        $staff = Role::create(['name' => 'Staff', 'guard_name' => 'web']);
        $staff->givePermissionTo('view_guide');
        $writer = $this->userWithPermissions(['update_guide']);

        $migrate = $this->start('migrate');
        // Commands a seeder calls (Artisan::call) are part of it
        $this->finish('cache:clear', $this->start('cache:clear'));
        $seed = $this->start('db:seed');
        (new ForgetfulPermissionsSeeder)->run();
        $cashier = Role::create(['name' => 'Cashier', 'guard_name' => 'web']);
        $this->finish('db:seed', $seed);
        $this->assertFalse(app(Permissions::class)->present(), 'not restored inside migrate');

        $this->finish('migrate', $migrate, 1);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue(app(Permissions::class)->present());
        $this->assertTrue($staff->fresh()->hasPermissionTo('view_guide'));
        $this->assertTrue($writer->fresh()->hasPermissionTo('update_guide'));
        $this->assertTrue($cashier->fresh()->hasPermissionTo('view_guide'), 'a role the seeder created can read');
    }

    public function test_rebuilding_the_database_keeps_role_grants_but_not_user_grants(): void
    {
        config(['guide.access.readers_on_install' => ['Cashier']]);
        $staff = Role::create(['name' => 'Staff', 'guard_name' => 'web']);
        $staff->givePermissionTo('view_guide');
        $writer = $this->userWithPermissions(['update_guide']);

        $fresh = $this->start('migrate:fresh');
        (new ForgetfulPermissionsSeeder)->run();
        $cashier = Role::create(['name' => 'Cashier', 'guard_name' => 'web']);
        $cook = Role::create(['name' => 'Cook', 'guard_name' => 'web']);
        $this->finish('migrate:fresh', $fresh);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($staff->fresh()->hasPermissionTo('view_guide'));
        $this->assertFalse($writer->fresh()->hasPermissionTo('update_guide'), 'user ids may be other people now');
        $this->assertTrue($cashier->fresh()->hasPermissionTo('view_guide'));
        $this->assertFalse($cook->fresh()->hasPermissionTo('view_guide'), 'not on the readers list');
    }

    public function test_who_columns_copy_the_users_key_and_empty_when_the_user_goes(): void
    {
        Schema::dropIfExists('uuid_notes');
        Schema::dropIfExists('uuid_people');
        Schema::create('uuid_people', fn (Blueprint $table) => $table->uuid('id')->primary());
        config(['auth.providers.users.model' => UuidPerson::class]);

        try {
            Schema::create('uuid_notes', function (Blueprint $table) {
                $table->id();
                UserColumn::add($table, 'created_by');
            });
            $key = collect(Schema::getForeignKeys('uuid_notes'))->firstWhere('columns', ['created_by']);
            $this->assertSame(['uuid_people', ['id'], 'set null'], [$key['foreign_table'], $key['foreign_columns'], strtolower($key['on_delete'])]);

            $person = UuidPerson::create();
            DB::table('uuid_notes')->insert(['created_by' => $person->id]);
            $person->delete();

            $this->assertSame(1, DB::table('uuid_notes')->count());
            // SQLite enforces foreign keys only outside the test's transaction
            if (DB::getDriverName() !== 'sqlite') {
                $this->assertNull(DB::table('uuid_notes')->value('created_by'));
            }
        } finally {
            Schema::dropIfExists('uuid_notes');
            Schema::dropIfExists('uuid_people');
        }
    }

    private function useTreeModules(): void
    {
        config(['guide.access.module.table' => 'tree_modules']);
        DB::table('permissions')->update(['module_id' => null]);
    }

    private function module(string $name, string $slug, ?int $parent, int $order): int
    {
        return (int) DB::table('tree_modules')->insertGetId(['name' => $name, 'slug' => $slug, 'display_name' => $name, 'parent_id' => $parent, 'sort_order' => $order]);
    }

    private function start(string $command): ArrayInput
    {
        event(new CommandStarting($command, $input = new ArrayInput([]), new NullOutput));

        return $input;
    }

    private function finish(string $command, ArrayInput $input, int $exitCode = 0): void
    {
        event(new CommandFinished($command, $input, new NullOutput, $exitCode));
    }
}
