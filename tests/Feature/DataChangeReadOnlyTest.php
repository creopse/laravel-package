<?php

// The data_changes table tells clients when to refetch what they cached.
// Only DataChangeObserver writes it: the API reads it, without a session,
// and offers no way to change it.

use Creopse\Creopse\Models\DataChange;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function makeDataChange(string $tableName): DataChange
{
    return DataChange::create(['table_name' => $tableName, 'change_id' => (string) Str::uuid()]);
}

it('allows anonymous reads', function () {
    $dataChange = makeDataChange('things');

    $this->getJson('/api/data-changes')->assertOk();
    $this->getJson("/api/data-changes/{$dataChange->id}")->assertOk();
    $this->getJson('/api/data-changes/table/things')->assertOk();
});

it('offers no way to write, signed in or not', function (bool $signedIn) {
    $dataChange = makeDataChange('things');

    if ($signedIn) {
        Sanctum::actingAs(User::factory()->create(), ['*']);
    }

    $this->postJson('/api/data-changes', ['table_name' => 'pages'])->assertMethodNotAllowed();
    $this->putJson("/api/data-changes/{$dataChange->id}", ['table_name' => 'tampered'])->assertMethodNotAllowed();
    $this->patchJson("/api/data-changes/{$dataChange->id}", ['table_name' => 'tampered'])->assertMethodNotAllowed();
    $this->deleteJson("/api/data-changes/{$dataChange->id}")->assertMethodNotAllowed();

    expect($dataChange->refresh()->table_name)->toBe('things')
        ->and(DataChange::where('table_name', 'pages')->exists())->toBeFalse();
})->with(['signed in' => true, 'anonymous' => false]);
