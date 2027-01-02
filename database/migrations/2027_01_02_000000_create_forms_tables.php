<?php

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Models\Permission;
use Creopse\Creopse\Models\Role;
use Creopse\Creopse\Models\Section;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table) {
            $table->id();
            // What the pages of the site call it. Its former names still lead to it
            $table->string('name', 100)->unique();
            $table->json('former_names')->nullable();
            $table->text('title');
            $table->json('fields');
            $table->json('settings');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('form_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            // With the labels of that day: the form can change afterwards
            $table->json('data');
            // Its values alone: the search would find the labels in every message
            $table->longText('search_text')->nullable();
            $table->string('status', 20)->default('new');
            $table->text('note')->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('page', 500)->nullable();
            $table->timestamps();
            $table->index(['form_id', 'status']);
            $table->index('created_at');
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => PermissionList::MANAGE_FORM_MESSAGES->value,
            'guard_name' => AccessGuard::ADMIN->value,
        ], [
            'display_name' => PermissionList::MANAGE_FORM_MESSAGES->label(),
            'description' => PermissionList::MANAGE_FORM_MESSAGES->description(),
        ]);

        Role::whereIn('name', [UserRole::SUPER_ADMIN->value, UserRole::ADMIN->value])
            ->where('guard_name', AccessGuard::ADMIN->value)
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));

        // Drawn by the toolkit, when the site has no section of this name
        Section::firstOrCreate(['name' => 'SiteForm'], [
            'title' => '{"fr":"Formulaire","en":"Form"}',
            'data_structure' => ['index' => [
                ['key' => 'form', 'label' => '{"fr":"Formulaire","en":"Form"}', 'type' => 'form', 'required' => true, 'options' => []],
                ['key' => 'title', 'label' => '{"fr":"Titre","en":"Title"}', 'type' => 'i18n-text', 'required' => false, 'options' => []],
                ['key' => 'text', 'label' => '{"fr":"Texte","en":"Text"}', 'type' => 'i18n-textarea', 'required' => false, 'options' => []],
            ]],
        ]);
    }

    public function down(): void
    {
        Section::where('name', 'SiteForm')->delete();
        Permission::where('name', PermissionList::MANAGE_FORM_MESSAGES->value)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Schema::dropIfExists('form_messages');
        Schema::dropIfExists('forms');
    }
};
