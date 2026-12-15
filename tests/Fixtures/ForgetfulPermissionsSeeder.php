<?php

namespace Cheezious\Guide\Tests\Fixtures;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Like a permissions seeder that keeps only the modules and permissions it
 * lists, deleting everything else (the guide's included).
 */
class ForgetfulPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('modules')->where('slug', '!=', 'users')->delete();
        Permission::whereNotIn('name', ['view_user', 'view_folder', 'upload_file', 'view_activity_log'])->get()->each->delete();
    }
}
