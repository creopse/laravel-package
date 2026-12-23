<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Sanctum::actingAs(
    User::factory()->create()->givePermissionTo(PermissionList::MANAGE_CONTENT->value),
    ['*'],
));

it('refuses an e-mail address of the site that is not one, and saves nothing', function () {
    $this->putJson('/api/app-information', ['name' => 'New name', 'email' => 'not-an-address'])->assertUnprocessable();

    expect(AppInformation::where('value', 'New name')->exists())->toBeFalse();
});

it('accepts an address, or none', function (?string $email) {
    $this->putJson('/api/app-information', ['email' => $email])->assertOk();

    expect(AppInformation::where('key', 'email')->value('value'))->toBe($email);
})->with(['contact@example.com', null]);
