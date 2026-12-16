<?php

use Cheezious\Guide\Support\Permissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Creates the guide permissions (and their module, when the app groups
     * permissions in modules) and lets the roles access.readers_on_install names read the guide.
     */
    public function up(): void
    {
        $permissions = app(Permissions::class);
        $permissions->sync();

        $permissions->grantReadingToAllRoles();
    }

    public function down(): void
    {
        app(Permissions::class)->remove();
    }
};
