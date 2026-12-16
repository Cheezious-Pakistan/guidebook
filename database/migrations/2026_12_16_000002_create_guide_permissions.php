<?php

use Cheezious\Guide\Support\Owned;
use Cheezious\Guide\Support\Permissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Creates the guide permissions (and their module, when the app groups
     * permissions in modules) and lets the roles access.readers_on_install names
     * read the guide. guide_owned records what was created, so rolling back
     * removes only that.
     */
    public function up(): void
    {
        Owned::create();

        $permissions = app(Permissions::class);
        $permissions->sync();
        $permissions->grantReadingToAllRoles();
    }

    public function down(): void
    {
        app(Permissions::class)->remove();
        Owned::drop();
    }
};
