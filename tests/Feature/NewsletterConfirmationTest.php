<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\NewsletterCampaign;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\ConfirmNewsletterEmail;
use Creopse\Creopse\Services\NewsletterConfirmation;
use Creopse\Creopse\Services\NewsletterSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp', 'mail.mailers.smtp.host' => 'mail.site.test', 'app.url' => 'https://site.test']);
    Notification::fake();
    $this->subscribe = fn (string $email = 'ann@example.com') => $this->postJson('/api/newsletter/emails', ['email' => $email])->assertCreated();
    $this->link = function () {
        $url = null;
        Notification::assertSentOnDemand(ConfirmNewsletterEmail::class, function ($notification) use (&$url) {
            $url = $notification->url;

            return true;
        });

        return str_replace('https://site.test', '', $url);
    };
});

it('asks the owner of the address before it subscribes them', function () {
    expect(($this->subscribe)()->json('data'))->toBe(['email' => 'ann@example.com', 'needsConfirmation' => true]);
    expect(NewsletterEmail::subscribed()->count())->toBe(0);

    $campaign = NewsletterCampaign::create(['title' => 'A', 'subject' => 'A', 'content' => 'A', 'raw_content' => 'A', 'recipients' => ['ann@example.com']]);
    expect(app(NewsletterSender::class)->launch($campaign))->toBeNull();

    $ann = NewsletterEmail::where('email', 'ann@example.com')->first();
    $url = str_replace('https://site.test', '', NewsletterConfirmation::url($ann));

    // Opening the link is not enough: some mailboxes do it by themselves
    $this->get($url)->assertOk()->assertSee('method="post"', false);
    expect($ann->fresh()->isSubscribed())->toBeFalse();

    $this->post($url)->assertOk()->assertDontSee('method="post"', false);
    expect($ann->fresh()->isSubscribed())->toBeTrue()
        ->and($ann->fresh()->confirmed_at)->not->toBeNull()
        ->and(app(NewsletterSender::class)->launch($campaign))->not->toBeNull();

    // Twice is fine
    $this->post($url)->assertOk();
});

it('sends a link that works, in the language of the visitor', function () {
    $this->withHeader('Accept-Language', 'fr')->postJson('/api/newsletter/emails', ['email' => 'ann@example.com'])->assertCreated();

    $this->post(($this->link)())->assertOk();
    expect(NewsletterEmail::sole()->isSubscribed())->toBeTrue();

    Notification::assertSentOnDemand(ConfirmNewsletterEmail::class, function ($notification) {
        app()->setLocale($notification->locale);
        $mail = $notification->toMail(new stdClass);

        return $mail->actionText === 'Confirmer mon inscription' && str_starts_with($mail->actionUrl, 'https://site.test/newsletter/confirm/');
    });
});

it('refuses a link that is forged, too old or for another address', function () {
    ($this->subscribe)();
    $ann = NewsletterEmail::sole();
    $url = ($this->link)();

    $this->post(strtok($url, '?'))->assertForbidden();

    $ann->update(['email' => 'new@example.com']);
    $this->post($url)->assertForbidden();
    $ann->update(['email' => 'ann@example.com']);

    $this->travel(NewsletterConfirmation::VALID_DAYS + 1)->days();
    $this->get($url)->assertForbidden()->assertSee('no longer works');
    $this->post($url)->assertForbidden();
    expect($ann->fresh()->isSubscribed())->toBeFalse();

    // Nothing remains of an address that nobody confirmed
    $this->artisan('model:prune', ['--model' => [NewsletterEmail::class]]);
    expect(NewsletterEmail::count())->toBe(0);
});

it('needs a new agreement from someone who left', function () {
    $ann = NewsletterEmail::create(['email' => 'ann@example.com', 'unsubscribed_at' => now()->subYear()]);
    ($this->subscribe)();
    expect($ann->fresh()->unsubscribed_at)->not->toBeNull();

    $url = ($this->link)();
    $this->post($url)->assertOk();
    expect($ann->fresh()->isSubscribed())->toBeTrue();

    // The same link does not bring them back once they have left again
    $ann->fresh()->update(['unsubscribed_at' => now()]);
    $this->post($url)->assertForbidden();
    expect($ann->fresh()->isSubscribed())->toBeFalse();
});

it('does not write to a subscriber again, nor fill a mailbox', function () {
    NewsletterEmail::create(['email' => 'bob@example.com']);
    ($this->subscribe)('bob@example.com')->assertJsonPath('data.needsConfirmation', true);
    Notification::assertNothingSent();

    foreach (range(1, 5) as $time) {
        ($this->subscribe)();
        $this->travel(1)->minutes();
    }

    // The tests run what follows the response again at each request: count the links
    $links = [];
    Notification::assertSentOnDemand(ConfirmNewsletterEmail::class, function ($notification) use (&$links) {
        return (bool) $links[$notification->url] = true;
    });
    expect($links)->toHaveCount(3);
});

it('subscribes at once when it cannot or must not ask', function (Closure $change) {
    $change();

    ($this->subscribe)()->assertJsonPath('data.needsConfirmation', false);

    expect(NewsletterEmail::sole()->isSubscribed())->toBeTrue();
    Notification::assertNothingSent();
})->with([
    'no mail server' => fn () => config(['mail.default' => 'log', 'mail.mailers.log.transport' => 'log']),
    'turned off' => fn () => AppSetting::updateOrCreate(['key' => AppSetting::CONFIRM_NEWSLETTER], ['value' => '0']),
]);

it('trusts those who manage the newsletter', function () {
    $manager = User::factory()->create();
    $manager->givePermissionTo(PermissionList::MANAGE_CONTENT->value);
    Sanctum::actingAs($manager, ['*']);

    ($this->subscribe)();
    $this->postJson('/api/newsletter/emails/import', ['emails' => ['bob@example.com']])->assertOk();

    expect(NewsletterEmail::subscribed()->count())->toBe(2);
    Notification::assertNothingSent();
});

it('does not subscribe an unconfirmed address when the migration is undone', function () {
    ($this->subscribe)('waiting@example.com');
    NewsletterEmail::create(['email' => 'known@example.com']);

    $migration = require __DIR__.'/../../database/migrations/2026_12_24_100000_add_comment_approval_and_newsletter_confirmation.php';
    $migration->down();
    $left = DB::table('newsletter_emails')->whereNull('unsubscribed_at')->pluck('email')->all();
    $migration->up();

    expect($left)->toBe(['known@example.com']);
});
