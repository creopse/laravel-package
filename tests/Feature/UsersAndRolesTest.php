<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Mail\CommonMail;
use Creopse\Creopse\Models\Role;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\VideoItem;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Mail::fake();
    $this->super = User::factory()->create(['firstname' => 'Super', 'lastname' => 'Admin', 'username' => 'root', 'email' => 'root@example.org'])
        ->syncRoles(['super-admin']);
    Sanctum::actingAs($this->super, ['*']);
});

it('sends to each imported user the password that opens their account', function () {
    $this->postJson('/api/users/import', [
        'users' => [
            ['firstname' => 'Awa', 'lastname' => 'Diallo', 'email' => 'awa@example.com', 'username' => ''],
            ['firstname' => 'Paul', 'lastname' => 'Kossi', 'email' => 'paul@example.com'],
        ],
        'profile_type' => ProfileType::ADMIN->value,
        'send_credentials_email' => true,
    ])->assertCreated();

    $passwords = [];
    Mail::assertQueued(CommonMail::class, function (CommonMail $mail) use (&$passwords) {
        preg_match('#<b>(.+)</b>#', $mail->contentData['message'], $match);
        $passwords[] = $match[1] ?? '';

        return Hash::check($match[1] ?? '', User::where('email', $mail->to[0]['address'])->sole()->password);
    });

    expect(array_unique($passwords))->toHaveCount(2);
});

it('takes every role away with an empty list, and leaves them without one', function () {
    $user = User::factory()->create()->syncRoles(['user']);

    $this->putJson("/api/users/{$user->id}", ['firstname' => 'Awa'])->assertOk();
    expect($user->fresh()->getRoleNames()->all())->toBe(['user']);

    $this->putJson("/api/users/{$user->id}", ['roles' => []])->assertOk();
    expect($user->fresh()->roles)->toBeEmpty();

    $this->putJson("/api/users/{$this->super->id}", ['roles' => []])->assertStatus(403);
});

it('says when an address is already used', function () {
    $user = User::factory()->create(['email' => 'awa@example.com']);

    $this->putJson("/api/users/{$user->id}", ['email' => 'root@example.org'])->assertStatus(422);
    $this->putJson("/api/users/{$user->id}", ['email' => 'awa@example.com', 'firstname' => 'Awa'])->assertOk();
    $this->putJson("/api/users/{$user->id}", ['roles' => ['unknown']])->assertStatus(422);
});

it('offers to bring back the deleted account that has the address', function () {
    $user = User::factory()->create(['email' => 'awa@example.com'])->syncRoles(['user']);
    $user->delete();
    $data = ['lastname' => 'Diallo', 'firstname' => 'Awa', 'email' => 'awa@example.com', 'password' => 'Password-123'];

    $this->postJson('/api/users', $data)
        ->assertStatus(409)
        ->assertJson(['errorCode' => 'user/deleted_account', 'data' => ['id' => $user->id]]);

    $this->postJson("/api/users/{$user->id}/restore")->assertOk();
    expect($user->fresh()->trashed())->toBeFalse()
        ->and($user->fresh()->getRoleNames()->all())->toBe(['user']);

    $this->postJson('/api/users', $data)->assertStatus(422);
});

it('does not let an administrator bring back or find a deleted super administrator', function () {
    $deleted = User::factory()->create(['email' => 'old@example.com'])->syncRoles(['super-admin']);
    $deleted->delete();
    Sanctum::actingAs(User::factory()->create()->syncRoles(['admin']), ['*']);

    $this->postJson("/api/users/{$deleted->id}/restore")->assertStatus(403);
    $this->postJson('/api/users', ['lastname' => 'a', 'firstname' => 'b', 'email' => 'old@example.com', 'password' => 'Password-123'])
        ->assertStatus(422);
});

it('finds a user by their full name, and filters every page', function () {
    User::factory()->create(['firstname' => 'Awa', 'lastname' => 'Diallo', 'profile_type' => null])->syncRoles(['user']);
    $total = fn (string $query) => $this->getJson('/api/users?pageSize=1&'.$query)->assertOk()->json('data.meta.total');

    expect($total('query=Awa+Diallo'))->toBe(1)
        ->and($total('query=diallo+awa'))->toBe(1)
        ->and($total('query=Awa+Admin'))->toBe(0)
        ->and($total('roles[]=super-admin'))->toBe(1)
        ->and($total('roles[]=super-admin&roles[]=user'))->toBe(2)
        ->and($total('profileTypes[]='.urlencode(ProfileType::ADMIN->value)))->toBe(User::where('profile_type', ProfileType::ADMIN->value)->count())
        ->and($total(''))->toBe(2);
});

it('answers clearly for a role that cannot be saved', function () {
    $role = fn (array $data = []) => $this->postJson('/api/roles', $data + ['name' => 'editor', 'display_name' => 'Editor', 'guard_name' => 'admin']);

    $role()->assertCreated();
    $role()->assertStatus(422);
    $role(['guard_name' => 'web'])->assertCreated();
    $role(['name' => 'other', 'guard_name' => 'unknown'])->assertStatus(422);
    $role(['name' => 'other', 'guard_name' => 'web', 'permissions' => [['name' => PermissionList::EDIT_USER->value]]])->assertStatus(422);
    $role(['name' => 'other', 'description' => '', 'permissions' => [['name' => PermissionList::EDIT_USER->value]]])->assertCreated();

    $saved = Role::where('name', 'other')->sole();
    $this->putJson("/api/roles/{$saved->id}", ['name' => 'other', 'display_name' => 'Same', 'guard_name' => 'admin'])->assertOk();
    $this->putJson("/api/roles/{$saved->id}", ['name' => 'editor', 'display_name' => 'Same', 'guard_name' => 'admin'])->assertStatus(422);
    expect($saved->fresh()->permissions)->toHaveCount(1);
});

it('answers clearly for a permission that cannot be saved', function () {
    $permission = ['name' => 'print', 'display_name' => 'Print', 'guard_name' => 'admin'];

    $id = $this->postJson('/api/permissions', $permission)->assertCreated()->json('data.id');
    $this->postJson('/api/permissions', $permission)->assertStatus(422);
    $this->putJson("/api/permissions/{$id}", ['display_name' => 'Print all'] + $permission)->assertOk();
});

it('counts the users of each role, without the deleted ones', function () {
    User::factory()->count(2)->create()->each->syncRoles(['user']);
    User::factory()->create()->syncRoles(['user'])->delete();

    $counts = collect($this->getJson('/api/roles')->assertOk()->json('data'))->pluck('usersCount', 'name');

    expect($counts[UserRole::USER->value])->toBe(2)
        ->and($counts[UserRole::SUPER_ADMIN->value])->toBe(1)
        ->and($counts[UserRole::ADMIN->value])->toBe(0);
});

it('searches the texts of the videos', function () {
    foreach (['Éclairage du stade' => 'Stadium lights', 'Visite' => 'Tour'] as $fr => $en) {
        VideoItem::create(['title' => json_encode(['fr' => $fr, 'en' => $en]), 'path' => 'x', 'source' => 'youtube', 'is_visible' => true]);
    }
    $total = fn (string $query) => $this->getJson('/api/video-items?pageSize=5&query='.urlencode($query))->assertOk()->json('data.meta.total');

    expect($total('eclairage'))->toBe(1)
        ->and($total('stadium LIGHTS'))->toBe(1)
        ->and($total('fr'))->toBe(0);
});
