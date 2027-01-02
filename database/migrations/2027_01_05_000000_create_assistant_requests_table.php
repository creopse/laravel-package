<?php

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Models\Permission;
use Creopse\Creopse\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('task', 40);
            $table->string('model', 60);
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            // In dollars, at the price of that day
            $table->decimal('cost', 12, 6);
            $table->timestamp('created_at')->nullable()->index();
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => PermissionList::USE_ASSISTANT->value,
            'guard_name' => AccessGuard::ADMIN->value,
        ], [
            'display_name' => PermissionList::USE_ASSISTANT->label(),
            'description' => PermissionList::USE_ASSISTANT->description(),
        ]);

        Role::whereIn('name', [UserRole::SUPER_ADMIN->value, UserRole::ADMIN->value])
            ->where('guard_name', AccessGuard::ADMIN->value)
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
    }

    public function down(): void
    {
        Permission::where('name', PermissionList::USE_ASSISTANT->value)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Schema::dropIfExists('assistant_requests');
    }
};
