<?php

use Creopse\Creopse\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function giveNotification(User $user): string
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'test',
        'data' => ['title' => 'Hello'],
    ])->getKey();
}

it('marks all the notifications of the user as read, and only theirs', function () {
    [$user, $other] = User::factory()->count(2)->create()->all();
    giveNotification($user);
    giveNotification($user);
    giveNotification($other);

    Sanctum::actingAs($user, ['*']);
    $this->putJson('/api/notifications/mark-all')->assertOk();

    expect($user->unreadNotifications()->count())->toBe(0)
        ->and($user->readNotifications()->count())->toBe(2)
        ->and($other->unreadNotifications()->count())->toBe(1);
});

it('marks or deletes one notification, never that of someone else', function () {
    [$user, $other] = User::factory()->count(2)->create()->all();
    $own = giveNotification($user);
    $foreign = giveNotification($other);

    Sanctum::actingAs($user, ['*']);
    $this->putJson("/api/notifications/mark/{$foreign}")->assertNotFound();
    $this->deleteJson("/api/notifications/{$foreign}")->assertNotFound();
    $this->putJson("/api/notifications/mark/{$own}")->assertOk();

    expect($user->unreadNotifications()->count())->toBe(0);

    $this->deleteJson("/api/notifications/{$own}")->assertOk();

    expect($user->notifications()->count())->toBe(0)
        ->and($other->unreadNotifications()->count())->toBe(1);
});
