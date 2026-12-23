<?php

// Managing users or roles must not give more rights than one has: an
// administrator could give themselves the role of the super administrators,
// change the password of one, or delete them all.

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Models\Permission;
use Creopse\Creopse\Models\Role;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

class SiteAccount extends User
{
    protected $table = 'users';
}

beforeEach(function () {
    Mail::fake();
    $this->super = accountWith(UserRole::SUPER_ADMIN);
    $this->admin = accountWith(UserRole::ADMIN);
});

function accountWith(UserRole|string|null $role = null): User
{
    $user = User::factory()->create(['account_status' => AccountStatus::ENABLED->value]);

    return $role ? $user->syncRoles([$role instanceof UserRole ? $role->value : $role]) : $user;
}

function signedAs(User $user): void
{
    Sanctum::actingAs($user, ['*']);
}

function roleNamed(string $name): Role
{
    return Role::where('name', $name)->firstOrFail();
}

function roleData(array $data = []): array
{
    return $data + ['name' => 'editor', 'display_name' => 'Editor', 'description' => 'x', 'guard_name' => 'admin', 'permissions' => []];
}

it('does not let an administrator give the role of the super administrators', function () {
    signedAs($this->admin);

    $this->putJson("/api/users/{$this->admin->id}", ['roles' => ['super-admin']])
        ->assertStatus(403)->assertJson(['errorCode' => 'access/not_enough_rights']);
    $this->putJson('/api/users/'.accountWith()->id, ['roles' => ['super-admin']])->assertStatus(403);
    $this->postJson('/api/users', [
        'lastname' => 'a', 'firstname' => 'b', 'email' => 'new@example.com', 'password' => 'Password-123', 'roles' => ['super-admin'],
    ])->assertStatus(403);

    expect($this->admin->fresh()->getRoleNames()->all())->toBe(['admin'])
        ->and(User::where('email', 'new@example.com')->exists())->toBeFalse();
});

it('does not let an administrator touch a super administrator', function () {
    signedAs($this->admin);

    $this->putJson("/api/users/{$this->super->id}", [
        'email' => 'mine@example.com', 'password' => 'Password-123', 'send_credentials_email' => true, 'account_status' => 0,
    ])->assertStatus(403);
    $this->deleteJson("/api/users/{$this->super->id}")->assertStatus(403);

    $super = $this->super->fresh();
    expect($super->email)->toBe($this->super->email)
        ->and(Hash::check('Password-123', $super->password))->toBeFalse()
        ->and($super->account_status)->toBe(AccountStatus::ENABLED->value);
});

it('recognises a super administrator whose role is saved for the model of the site', function () {
    config(['auth.providers.users.model' => SiteAccount::class]);
    DB::table('model_has_roles')->where('model_id', $this->super->id)->update(['model_type' => SiteAccount::class]);
    signedAs($this->admin);

    $this->deleteJson("/api/users/{$this->super->id}")->assertStatus(403);
});

it('lets an administrator manage the others', function () {
    $member = accountWith(UserRole::USER);
    signedAs($this->admin);

    $this->putJson("/api/users/{$member->id}", ['firstname' => 'Awa', 'roles' => ['admin']])->assertOk();
    $this->putJson("/api/users/{$member->id}", ['account_status' => 0])->assertOk();

    expect($member->fresh()->firstname)->toBe('Awa')
        ->and($member->fresh()->getRoleNames()->all())->toBe(['admin']);

    $this->deleteJson("/api/users/{$member->id}")->assertOk();
});

it('refuses to give or manage rights one does not have', function () {
    $role = Role::create(['name' => 'operator', 'guard_name' => 'admin', 'display_name' => 'Operator', 'description' => 'x']);
    $role->givePermissionTo(PermissionList::MANAGE_BACKUPS->value);
    $operator = accountWith('operator');
    $member = accountWith(UserRole::USER);
    signedAs($this->admin);

    $this->putJson("/api/users/{$member->id}", ['roles' => ['operator']])->assertStatus(403);
    $this->putJson("/api/users/{$operator->id}", ['firstname' => 'x'])->assertStatus(403);
});

it('lets someone who only manages users manage the members of the site', function () {
    $manager = accountWith();
    $manager->givePermissionTo(PermissionList::EDIT_USER->value);
    signedAs($manager);

    $this->putJson('/api/users/'.accountWith(UserRole::USER)->id, ['firstname' => 'Awa', 'roles' => ['user']])->assertOk();
    $this->putJson("/api/users/{$this->admin->id}", ['firstname' => 'Awa'])->assertStatus(403);
});

it('keeps one from locking themselves out', function () {
    signedAs($this->super);

    $this->deleteJson("/api/users/{$this->super->id}")
        ->assertStatus(403)->assertJson(['errorCode' => 'access/own_account']);
    $this->putJson("/api/users/{$this->super->id}", ['account_status' => 0])->assertStatus(403);
    $this->putJson("/api/users/{$this->super->id}", ['roles' => ['admin']])
        ->assertStatus(403)->assertJson(['errorCode' => 'access/last_super_admin']);

    // One whose account is disabled does not count
    $other = accountWith(UserRole::SUPER_ADMIN);
    $other->update(['account_status' => AccountStatus::DISABLED->value]);
    $this->putJson("/api/users/{$this->super->id}", ['roles' => ['admin']])->assertStatus(403);

    $other->update(['account_status' => AccountStatus::ENABLED->value]);
    $this->putJson("/api/users/{$this->super->id}", ['roles' => ['admin']])->assertOk();
});

it('lets a super administrator manage another one', function () {
    $other = accountWith(UserRole::SUPER_ADMIN);
    signedAs($this->super);

    $this->putJson("/api/users/{$other->id}", ['firstname' => 'Awa', 'roles' => ['super-admin']])->assertOk();
    $this->deleteJson("/api/users/{$other->id}")->assertOk();
});

it('protects the roles of Creopse', function () {
    signedAs($this->super);

    foreach (UserRole::cases() as $role) {
        $this->deleteJson('/api/roles/'.roleNamed($role->value)->id)
            ->assertStatus(403)->assertJson(['errorCode' => 'access/protected']);
    }

    $this->putJson('/api/roles/'.roleNamed('super-admin')->id, roleData(['name' => 'super-admin']))->assertStatus(403);
    $this->putJson('/api/roles/'.roleNamed('user')->id, roleData(['name' => 'member']))->assertStatus(403);
    $this->postJson('/api/roles', roleData(['name' => 'super-admin', 'guard_name' => 'web']))->assertStatus(403);

    expect(roleNamed('super-admin')->permissions)->toHaveCount(count(PermissionList::cases()));
});

it('lets a role manager give only the permissions they have', function () {
    $this->admin->givePermissionTo(PermissionList::MANAGE_ROLES->value);
    signedAs($this->admin->fresh());

    $this->postJson('/api/roles', roleData(['permissions' => [['name' => PermissionList::MANAGE_BACKUPS->value]]]))->assertStatus(403);
    $this->putJson('/api/roles/'.roleNamed('admin')->id, roleData([
        'name' => 'admin', 'permissions' => [['name' => PermissionList::MANAGE_BACKUPS->value]],
    ]))->assertStatus(403);

    $this->postJson('/api/roles', roleData(['permissions' => [['name' => PermissionList::MANAGE_NEWS->value]]]))->assertCreated();
    $role = roleNamed('editor');
    $this->putJson("/api/roles/{$role->id}", roleData(['name' => 'writer']))->assertOk();
    $this->deleteJson("/api/roles/{$role->id}")->assertOk();
});

it('protects the permissions of Creopse', function () {
    signedAs($this->super);
    $permission = Permission::where('name', PermissionList::EDIT_USER->value)->first();
    $own = Permission::create(['name' => 'print', 'guard_name' => 'admin', 'display_name' => 'Print', 'description' => 'x']);

    $this->deleteJson("/api/permissions/{$permission->id}")->assertStatus(403);
    $this->putJson("/api/permissions/{$permission->id}", ['name' => 'x', 'display_name' => 'x', 'description' => 'x', 'guard_name' => 'admin'])->assertStatus(403);
    $this->deleteJson("/api/permissions/{$own->id}")->assertOk();
});

it('does not bring back a deleted super administrator with an import', function () {
    $this->super->delete();
    signedAs($this->admin);

    $this->postJson('/api/users/import', ['users' => [['firstname' => 'a', 'lastname' => 'b', 'email' => $this->super->email]]])->assertCreated();

    expect($this->super->fresh()->trashed())->toBeTrue();
});

it('does not let a member of the site open the panel with a profile of administrator', function () {
    $member = accountWith(UserRole::USER);
    signedAs($member);

    $this->postJson('/api/auth/profile', ['id' => $member->id, 'type' => ProfileType::ADMIN->value, 'profile_data' => []])->assertStatus(403);

    expect($member->fresh()->profile_type)->toBeNull();
});
