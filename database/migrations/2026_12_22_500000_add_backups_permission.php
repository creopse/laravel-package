<?php

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Models\Permission;
use Creopse\Creopse\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * For the super admin only: a backup holds the data of everyone.
     */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => PermissionList::MANAGE_BACKUPS->value,
            'guard_name' => AccessGuard::ADMIN->value,
        ], [
            'display_name' => PermissionList::MANAGE_BACKUPS->label(),
            'description' => PermissionList::MANAGE_BACKUPS->description(),
        ]);

        Role::where('name', UserRole::SUPER_ADMIN->value)
            ->where('guard_name', AccessGuard::ADMIN->value)
            ->first()
            ?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Permission::where('name', PermissionList::MANAGE_BACKUPS->value)->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
