<?php

use Cheezious\Guide\Support\Permissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Creates the guide permissions (and their module, when the app groups
     * permissions in modules) and lets every existing role read the guide.
     */
    public function up(): void
    {
        $permissions = app(Permissions::class);
        $permissions->sync();

        if (config('guide.access.readers_on_install') === 'all_roles') {
            $permissions->grantReadingToAllRoles();
        }
    }

    public function down(): void
    {
        app(Permissions::class)->remove();
    }
};
