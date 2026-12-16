<?php

class ModulesAndPermissionsSeeder
{
    private function removeOrphanModules(array $modules): void
    {
        Module::whereNotIn('slug', array_column($modules, 'slug'))->get()->each(function ($module) {
            $module->delete();
        });
    }

    private function grantSubAdmin($role): void
    {
        $role->syncPermissions(Permission::whereNotIn('name', ['delete_user'])->get());
    }

    private function grantRoles($superAdmin, $agent): void
    {
        $superAdmin->syncPermissions(Permission::all());
        $agent->syncPermissions(['view_user']);
    }
}
