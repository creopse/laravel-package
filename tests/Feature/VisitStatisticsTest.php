<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserSession;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

function recordedVisit(string $date, ?string $iso = null, string $ip = '203.0.113.7'): void
{
    UserSession::forceCreate([
        'ip_address' => $ip,
        'user_agent' => 'Firefox',
        'location_data' => $iso === null ? null : ['ip' => $ip, 'iso' => $iso],
        'created_at' => Carbon::parse($date),
    ]);
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-23 15:00:00');
    $user = User::factory()->create(['profile_type' => ProfileType::ADMIN->value]);
    $user->givePermissionTo(PermissionList::VIEW_DASHBOARD->value);
    Sanctum::actingAs($user, ['*']);
});

afterEach(fn () => Carbon::setTestNow());

it('counts the visits of the last thirty days, and of the thirty before', function () {
    recordedVisit('2026-12-23 00:00:00', 'TG');
    recordedVisit('2026-12-23 14:59:00');
    recordedVisit('2026-11-24 00:00:00', 'TG');
    recordedVisit('2026-11-23 23:59:59', 'FR');
    recordedVisit('2026-10-25 00:00:00', 'FR');
    recordedVisit('2026-10-24 23:59:59', 'FR');

    $data = $this->getJson('/api/visits')->assertOk()->json('data');

    expect($data)->toMatchArray(['total' => 6, 'period' => 3, 'previousPeriod' => 2])
        ->and($data['days'])->toHaveCount(30)
        ->and($data['days'][0])->toBe(['date' => '2026-11-24', 'count' => 1])
        ->and($data['days'][1])->toBe(['date' => '2026-11-25', 'count' => 0])
        ->and($data['days'][29])->toBe(['date' => '2026-12-23', 'count' => 2]);
});

it('ranks the countries of the period', function () {
    recordedVisit('2026-12-20', 'BJ');
    recordedVisit('2026-12-21', 'TG');
    recordedVisit('2026-12-22', 'tg');
    recordedVisit('2026-12-22', '');
    recordedVisit('2026-10-01', 'FR');

    expect($this->getJson('/api/visits')->json('data.countries'))
        ->toBe([['iso' => 'TG', 'count' => 2], ['iso' => 'BJ', 'count' => 1]]);
});

it('gives nothing on the visitors themselves', function () {
    recordedVisit('2026-12-22', 'TG');
    recordedVisit('2026-12-23', 'TG', '198.51.100.4');

    expect($this->getJson('/api/visits')->getContent())->not->toContain('203.0.113.7')->not->toContain('Firefox');
    $this->getJson('/api/visitors')->assertOk()->assertExactJson(['data' => 2]);
});

it('answers with zeros on a new site', function () {
    $data = $this->getJson('/api/visits')->assertOk()->json('data');

    expect($data)->toMatchArray(['total' => 0, 'period' => 0, 'previousPeriod' => 0, 'countries' => []]);
});

it('leaves out those who manage the site, not its members', function () {
    $member = User::factory()->create(['profile_type' => null]);
    recordedVisit('2026-12-22', 'TG');
    UserSession::query()->update(['user_id' => $member->id]);

    // This very request is recorded too, for the account of the panel
    $this->getJson('/api/visits')->assertJsonPath('data.period', 1);
    expect($this->getJson('/api/visits')->json('data.total'))->toBe(1)
        ->and(UserSession::count())->toBe(2);
});
