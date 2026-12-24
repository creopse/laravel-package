<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Mail\NewsletterMail;
use Creopse\Creopse\Models\NewsletterCampaign;
use Creopse\Creopse\Models\NewsletterDelivery;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Models\NewsletterPhone;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\NewsletterSender;
use Creopse\Creopse\Services\SmsSender;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

function campaign(array $values = []): NewsletterCampaign
{
    return NewsletterCampaign::create([
        'title' => 'January', 'subject' => 'Hello', 'content' => '<h2>News</h2><p>Hi <strong>you</strong></p>', 'raw_content' => 'Hi & you',
        'recipients' => ['ann@example.com', 'bob@example.com'], ...$values,
    ]);
}

function asManager(): User
{
    $manager = User::factory()->create();
    $manager->givePermissionTo(PermissionList::MANAGE_CONTENT->value);
    Sanctum::actingAs($manager, ['*']);

    return $manager;
}

function statuses(): array
{
    return NewsletterDelivery::orderBy('id')->pluck('status')->all();
}

function smsSender(bool $works = true): SmsSender
{
    $sender = new class($works) extends SmsSender
    {
        public array $messages = [];

        public function __construct(private bool $works) {}

        public function send(string $to, string $text): void
        {
            if (! $this->works) {
                throw new RuntimeException('down');
            }
            $this->messages[] = [$to, $text];
        }
    };
    app()->instance(SmsSender::class, $sender);

    return $sender;
}

beforeEach(function () {
    foreach (['ann@example.com', 'bob@example.com'] as $email) {
        NewsletterEmail::create(['email' => $email]);
    }
});

it('sends a campaign to each subscriber, once the page has its answer', function () {
    Mail::fake();
    asManager();
    $campaign = campaign();

    $this->postJson("/api/newsletter/campaigns/{$campaign->id}/send")
        ->assertOk()
        ->assertJsonPath('data.sends.0.total', 2)
        ->assertJsonPath('data.sends.0.pending', 2);

    Mail::assertSent(NewsletterMail::class, 2);
    Mail::assertSent(NewsletterMail::class, fn ($mail) => $mail->hasTo('bob@example.com') && count($mail->to) === 1);

    $this->getJson('/api/newsletter/campaigns')->assertJsonPath('data.0.sends.0.sent', 2)->assertJsonPath('data.0.sends.0.pending', 0);
});

it('writes the content with its layout, a text version and a link to leave', function () {
    config(['app.url' => 'https://site.test']);
    $subscriber = NewsletterEmail::first();
    $mail = new NewsletterMail(
        campaign(['content' => "<p>Hi <strong>you</strong></p><img src=\"/storage/a.jpg\"><pre>a\n\n    *b*</pre><a href=\"//cdn.test/x\">x</a>"]),
        $url = NewsletterSender::unsubscribeUrl($subscriber),
    );

    $mail->assertSeeInHtml('you</strong></p>', false);
    $mail->assertSeeInHtml('src="https://site.test/storage/a.jpg"', false);
    $mail->assertSeeInHtml('*b*', false);
    $mail->assertSeeInHtml('//cdn.test/x"', false);
    $mail->assertDontSeeInHtml('&lt;strong', false);
    $mail->assertSeeInHtml(e($url), false);
    $mail->assertSeeInText('Hi & you');
    $mail->assertSeeInText($url);

    expect($url)->toStartWith('https://site.test/newsletter/unsubscribe/')
        ->and($mail->headers()->text)->toBe(['List-Unsubscribe' => "<{$url}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
});

it('unsubscribes from the link, after a confirmation', function () {
    $subscriber = NewsletterEmail::first();
    $url = str_replace(config('app.url'), '', NewsletterSender::unsubscribeUrl($subscriber));

    $this->get($url)->assertOk()->assertSee('method="post"', false);
    expect($subscriber->fresh()->unsubscribed_at)->toBeNull();

    // The button of the mail services
    $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
    expect($subscriber->fresh()->unsubscribed_at)->not->toBeNull()
        ->and(NewsletterEmail::whereNull('unsubscribed_at')->count())->toBe(1);

    // The link of someone else cannot be guessed
    $other = NewsletterEmail::where('email', 'bob@example.com')->first();
    $forged = str_replace("/{$subscriber->id}?", "/{$other->id}?", $url);

    expect($forged)->not->toBe($url);
    $this->post("/newsletter/unsubscribe/{$other->id}")->assertForbidden();
    $this->post($forged)->assertForbidden();
    expect($other->fresh()->unsubscribed_at)->toBeNull();
});

it('sends nothing to those who left, before or during the send', function () {
    Mail::fake();
    $campaign = campaign();
    NewsletterEmail::where('email', 'ann@example.com')->update(['unsubscribed_at' => now()]);

    $sender = app(NewsletterSender::class);
    expect($sender->launch($campaign)->deliveries()->pluck('recipient')->all())->toBe(['bob@example.com']);

    NewsletterEmail::where('email', 'bob@example.com')->update(['unsubscribed_at' => now()]);
    $sender->run(5);

    Mail::assertNothingSent();
    expect(statuses())->toBe(['skipped'])->and($sender->launch($campaign))->toBeNull();

    asManager();
    $this->postJson("/api/newsletter/campaigns/{$campaign->id}/send")->assertStatus(422)->assertJson(['errorCode' => 'newsletter/no_recipient']);
});

it('sends a text message to the phone numbers', function () {
    Mail::fake();
    $sms = smsSender();
    NewsletterPhone::create(['phone' => '+33612345678']);
    $campaign = campaign(['recipients' => ['+33612345678']]);

    app(NewsletterSender::class)->launch($campaign);
    app(NewsletterSender::class)->run(5);

    expect($sms->messages)->toBe([['+33612345678', 'Hi & you']])->and(statuses())->toBe(['sent']);
    Mail::assertNothingSent();
});

it('goes on after a failure, and sends again only what is missing', function () {
    Mail::fake();
    smsSender(works: false);
    NewsletterPhone::create(['phone' => '+33612345678']);
    asManager();
    $campaign = campaign(['recipients' => ['+33612345678', 'ann@example.com']]);

    $this->postJson("/api/newsletter/campaigns/{$campaign->id}/send")->assertOk();
    expect(statuses())->toEqualCanonicalizing(['sent', 'failed']);

    $sms = smsSender();
    $this->postJson("/api/newsletter/campaigns/{$campaign->id}/send", ['onlyMissing' => true])->assertOk()->assertJsonPath('data.sends.0.total', 1);
    expect($sms->messages)->toHaveCount(1);
    Mail::assertSent(NewsletterMail::class, 1);
});

it('does not try the whole list when the service is down', function () {
    smsSender(works: false);
    $phones = collect(range(1, 30))->map(fn ($i) => sprintf('+2299700%04d', $i));
    $phones->each(fn ($phone) => NewsletterPhone::create(['phone' => $phone]));
    app(NewsletterSender::class)->launch(campaign(['recipients' => $phones->all()]));

    Log::shouldReceive('error')->times(10);
    app(NewsletterSender::class)->run(10);

    expect(array_unique(statuses()))->toBe(['failed']);
});

it('refuses a second launch and a change during a send, and can stop it', function () {
    asManager();
    $campaign = campaign();
    app(NewsletterSender::class)->launch($campaign);

    $this->postJson("/api/newsletter/campaigns/{$campaign->id}/send")->assertStatus(409)->assertJson(['errorCode' => 'newsletter/already_sending']);
    $this->putJson("/api/newsletter/campaigns/{$campaign->id}", ['subject' => 'Other'])->assertStatus(409);

    $this->postJson("/api/newsletter/campaigns/{$campaign->id}/stop")->assertOk()->assertJsonPath('data.sends.0.stopped', 2);
    $this->putJson("/api/newsletter/campaigns/{$campaign->id}", ['subject' => 'Other'])->assertOk()->assertJsonPath('data.subject', 'Other');
});

it('goes on with a send that was cut, without doubling a message', function () {
    Mail::fake();
    app(NewsletterSender::class)->launch(campaign());
    NewsletterDelivery::first()->update(['status' => NewsletterDelivery::SENDING]);

    $this->artisan('creopse:send-newsletter')->assertSuccessful();
    expect(statuses())->toBe(['sending', 'sent']);

    $this->travel(11)->minutes();
    $this->artisan('creopse:send-newsletter');
    expect(statuses())->toBe(['failed', 'sent']);
    Mail::assertSent(NewsletterMail::class, 1);
});

it('sends a test to its author only', function () {
    Mail::fake();
    $manager = asManager();

    $this->postJson('/api/newsletter/campaigns/'.campaign()->id.'/test')->assertOk();

    Mail::assertSent(NewsletterMail::class, fn ($mail) => $mail->hasTo($manager->email) && $mail->unsubscribeUrl === null);
    expect(NewsletterDelivery::count())->toBe(0);
});

it('does not tell a visitor who is subscribed', function () {
    NewsletterEmail::where('email', 'ann@example.com')->update(['unsubscribed_at' => now()]);

    $new = $this->postJson('/api/newsletter/emails', ['email' => 'new@example.com', 'id' => 99, 'unsubscribedAt' => '2020-01-01'])->assertCreated();
    $known = $this->postJson('/api/newsletter/emails', ['email' => 'bob@example.com'])->assertCreated();
    $back = $this->postJson('/api/newsletter/emails', ['email' => 'ann@example.com'])->assertCreated();

    expect($new->json('data'))->toBe(['email' => 'new@example.com', 'needsConfirmation' => false])
        ->and($known->json('data'))->toBe(['email' => 'bob@example.com', 'needsConfirmation' => false])
        ->and($back->json('data'))->toBe(['email' => 'ann@example.com', 'needsConfirmation' => false])
        ->and(NewsletterEmail::whereNull('unsubscribed_at')->count())->toBe(3)
        ->and(NewsletterEmail::where('id', 99)->exists())->toBeFalse();

    $this->postJson('/api/newsletter/emails', ['email' => 'nope'])->assertStatus(422);
    $this->postJson('/api/newsletter/phones', ['phone' => '+33612345678'])->assertCreated();
    $this->postJson('/api/newsletter/phones', ['phone' => '+33612345678'])->assertCreated();
});

it('tells a manager that an address is already there', function () {
    asManager();
    $id = NewsletterEmail::where('email', 'ann@example.com')->value('id');

    $this->postJson('/api/newsletter/emails', ['email' => 'bob@example.com'])->assertStatus(422);
    $this->putJson("/api/newsletter/emails/{$id}", ['email' => 'bob@example.com'])->assertStatus(422);
    $this->putJson("/api/newsletter/emails/{$id}", ['email' => 'ann@example.com'])->assertOk();
});

it('imports a list without bringing back those who left', function () {
    asManager();
    NewsletterEmail::where('email', 'ann@example.com')->update(['unsubscribed_at' => now()]);

    $this->postJson('/api/newsletter/emails/import', ['emails' => ['ann@example.com', 'zoe@example.com', 'ZOE@example.com', 'nope', null, ' max@example.com ']])
        ->assertOk()->assertJsonPath('data.added', 2)->assertJsonPath('data.ignored', 3);

    expect(NewsletterEmail::whereNull('unsubscribed_at')->pluck('email')->all())->toBe(['bob@example.com', 'zoe@example.com', 'max@example.com']);
    $this->postJson('/api/newsletter/phones/import', ['phones' => ['+33612345678', '12']])->assertJsonPath('data.added', 1);
});

it('keeps all this from the other accounts', function (string $url) {
    $url = str_replace('{id}', (string) campaign()->id, $url);
    $this->postJson($url)->assertStatus(401);
    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->postJson($url)->assertForbidden();
})->with(['/api/newsletter/campaigns/{id}/send', '/api/newsletter/campaigns/{id}/stop', '/api/newsletter/campaigns/{id}/test', '/api/newsletter/emails/import', '/api/newsletter/phones/import']);
