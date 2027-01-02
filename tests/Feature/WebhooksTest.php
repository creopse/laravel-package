<?php

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\WebhookStatus;
use Creopse\Creopse\Events\Content\FormMessageEvent;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Models\FormMessage;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\Webhook;
use Creopse\Creopse\Models\WebhookDelivery;
use Creopse\Creopse\Services\Webhooks\PublicAddress;
use Creopse\Creopse\Services\Webhooks\Webhooks;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

/** An address that any server finds, so that no test asks the network */
const WEBHOOK_URL = 'https://1.1.1.1/hook';

function settingsManager(PermissionList ...$more): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value, [PermissionList::MANAGE_APP_SETTINGS, ...$more]));
    Sanctum::actingAs($user, ['*']);

    return $user;
}

function webhookFor(array $events, array $values = []): Webhook
{
    return Webhook::create(['name' => 'CRM', 'url' => WEBHOOK_URL, 'events' => $events, ...$values]);
}

/** Sends what waits, as the scheduler does */
function sendWebhooks(): void
{
    test()->artisan('creopse:send-webhooks')->assertSuccessful();
}

function messageOfForm(): FormMessage
{
    $form = Form::create(['name' => 'contact', 'title' => '{"fr":"Contact","en":"Contact us"}', 'settings' => [], 'fields' => []]);
    $entry = fn ($key, $type, $value) => ['key' => $key, 'type' => $type, 'label' => $key, 'value' => $value];

    return FormMessage::create(['form_id' => $form->id, 'locale' => 'fr', 'page' => '/contact', 'data' => [
        $entry('email', 'email', 'ada@example.com'), $entry('topic', 'select', '{"fr":"Devis","en":"Quote"}'),
        $entry('days', 'checkboxes', ['Lundi']), $entry('agree', 'consent', true), $entry('phone', 'phone', null),
        $entry('cv', 'file', ['name' => 'cv.pdf', 'size' => 12, 'path' => 'creopse-forms/1/secret.pdf']),
    ]]);
}

it('tells of a form message, signed as the other tool expects', function () {
    Http::fake();
    $webhook = webhookFor(['form.message']);
    webhookFor(['article.published']);
    webhookFor(['form.message'], ['is_active' => false]);

    FormMessageEvent::dispatch(messageOfForm()->id);
    sendWebhooks();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($webhook) {
        [$id, $time] = [$request->header('webhook-id')[0], $request->header('webhook-timestamp')[0]];
        $key = base64_decode(substr($webhook->secret, 6));
        $body = $request->data();

        return $request->url() === WEBHOOK_URL
            && $request->header('webhook-signature')[0] === 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$request->body()}", $key, true))
            && $body['type'] === 'form.message'
            && $body['data']['form'] === ['name' => 'contact', 'title' => ['fr' => 'Contact', 'en' => 'Contact us']]
            && $body['data']['fields'] === ['email' => 'ada@example.com', 'topic' => ['fr' => 'Devis', 'en' => 'Quote'], 'days' => ['Lundi'], 'agree' => true, 'phone' => null, 'cv' => ['name' => 'cv.pdf', 'size' => 12]]
            && ! str_contains($request->body(), 'secret.pdf');
    });

    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe(WebhookStatus::DELIVERED)->and($delivery->response_code)->toBe(200);

    sendWebhooks();
    Http::assertSentCount(1);
});

it('follows the life of an article', function () {
    Http::fake();
    webhookFor(['article.created', 'article.published', 'article.updated', 'article.deleted']);

    $article = NewsArticle::create(['slug' => 'title', 'title' => '{"fr":"Titre","en":"Title"}', 'status' => NewsArticleStatus::DRAFT->value]);
    $article->update(['status' => NewsArticleStatus::PUBLISHED->value, 'published_at' => null]);
    $article->delete();

    $events = WebhookDelivery::orderBy('id')->get();
    expect($events->pluck('event')->all())->toBe(['article.created', 'article.updated', 'article.published', 'article.deleted'])
        ->and(json_decode($events[2]->body, true)['data'])->toMatchArray(['id' => $article->id, 'title' => ['fr' => 'Titre', 'en' => 'Title'], 'is_published' => true])
        ->and(json_decode($events[3]->body, true)['data'])->toMatchArray(['id' => $article->id, 'permanently' => false]);
});

it('tries again later and later, then gives up', function () {
    Http::fake(['*' => Http::response('Down', 503)]);
    webhookFor(['form.message']);
    FormMessageEvent::dispatch(messageOfForm()->id);
    sendWebhooks();

    $delivery = WebhookDelivery::sole();
    expect($delivery)->status->toBe(WebhookStatus::PENDING)->attempts->toBe(1)->response_code->toBe(503)->response->toBe('Down');

    sendWebhooks();
    Http::assertSentCount(1);

    foreach ([1, 5, 30, 120, 720] as $minutes) {
        $this->travel($minutes)->minutes();
        $this->travel(2)->seconds();
        sendWebhooks();
    }

    expect($delivery->refresh())->status->toBe(WebhookStatus::FAILED)->attempts->toBe(6)->next_attempt_at->toBeNull();
    $this->travel(5)->days();
    sendWebhooks();
    Http::assertSentCount(6);
});

it('keeps the messages of a paused webhook until it is back', function () {
    Http::fake();
    $webhook = webhookFor(['form.message']);
    app(Webhooks::class)->prepare($webhook, 'form.message', ['id' => 1]);
    $webhook->update(['is_active' => false]);
    sendWebhooks();
    Http::assertNothingSent();

    $webhook->update(['is_active' => true]);
    sendWebhooks();
    Http::assertSentCount(1);
});

it('never sends a message twice at the same time, nor follows a redirect', function () {
    $webhook = webhookFor(['form.message']);
    $delivery = app(Webhooks::class)->prepare($webhook, 'form.message', ['id' => 1]);
    $again = null;
    Http::fake(function () use ($delivery, &$again) {
        $again = app(Webhooks::class)->attempt($delivery->id) ?? 'taken';

        return Http::response('', 302, ['Location' => 'http://127.0.0.1/']);
    });

    expect(app(Webhooks::class)->attempt($delivery->id))->status->toBe(WebhookStatus::PENDING)->response_code->toBe(302)
        ->and($again)->toBe('taken');
});

it('does not call the inside network', function (string $url) {
    Http::fake();
    $webhook = webhookFor(['form.message'], ['url' => $url]);
    $delivery = app(Webhooks::class)->prepare($webhook, 'form.message', []);

    expect(app(Webhooks::class)->attempt($delivery->id))->response_code->toBeNull()->response->toContain('private');
    Http::assertNothingSent();
})->with([
    'https://127.0.0.1/', 'https://10.0.0.5/', 'https://192.168.1.1/', 'https://169.254.169.254/latest/meta-data', 'https://100.64.0.1/',
    'https://0.0.0.0/', 'https://224.0.0.1/', 'https://[::1]/', 'https://[fd00::1]/', 'https://[fe80::1]/', 'https://[::ffff:127.0.0.1]/',
    'https://[64:ff9b::7f00:1]/', 'https://[2002:7f00:1::]/',
]);

it('calls the server it checked', function () {
    expect(app(PublicAddress::class)->curlOptions('https://1.1.1.1/hook')[CURLOPT_RESOLVE])->toBe(['1.1.1.1:443:1.1.1.1']);

    config(['creopse.webhooks.allow_private' => true]);
    expect(app(PublicAddress::class)->curlOptions('http://127.0.0.1:8000/'))->toBe([]);
});

it('is managed in the panel, without showing its secret', function () {
    settingsManager(PermissionList::MANAGE_NEWS);
    $made = $this->postJson('/api/webhooks', ['name' => 'CRM', 'url' => WEBHOOK_URL, 'events' => ['article.published']])->assertCreated()->json('data');
    expect($made)->not->toHaveKey('secret')->toMatchArray(['isActive' => true]);

    $secret = $this->getJson("/api/webhooks/{$made['id']}/secret")->assertOk()->json('data.secret');
    expect($secret)->toStartWith('whsec_')
        ->and(DB::table('webhooks')->value('secret'))->not->toContain($secret)
        ->and($this->postJson("/api/webhooks/{$made['id']}/secret")->json('data.secret'))->not->toBe($secret);

    Http::fake(['*' => Http::sequence()->push('Hi')->push('No', 500)->push('Yes')]);
    $this->postJson("/api/webhooks/{$made['id']}/test")->assertOk()->assertJsonPath('data.status', 'delivered');
    $failed = $this->postJson("/api/webhooks/{$made['id']}/test")->assertJsonPath('data.status', 'failed')->json('data.id');

    $this->getJson('/api/webhooks')->assertOk()->assertJsonPath('data.0.lastDelivery.responseCode', 500)->assertJsonMissingPath('data.0.lastDelivery.body');
    $this->getJson("/api/webhooks/{$made['id']}/deliveries")->assertJsonPath('data.meta.total', 2)->assertJsonMissingPath('data.items.0.body');
    $this->getJson("/api/webhook-deliveries/{$failed}")->assertJsonPath('data.response', 'No');
    $this->postJson("/api/webhook-deliveries/{$failed}/resend")->assertOk()->assertJsonPath('data.status', 'delivered');

    $this->putJson("/api/webhooks/{$made['id']}", ['name' => 'X', 'url' => WEBHOOK_URL, 'events' => ['page.updated'], 'isActive' => false])->assertOk()->assertJsonPath('data.isActive', false);
    $this->postJson("/api/webhook-deliveries/{$failed}/resend")->assertStatus(409);
    $this->deleteJson("/api/webhooks/{$made['id']}")->assertOk();
    expect(WebhookDelivery::count())->toBe(0);
});

it('refuses what could not work', function (array $values) {
    settingsManager();
    $this->postJson('/api/webhooks', ['name' => 'CRM', 'url' => WEBHOOK_URL, 'events' => ['page.updated'], ...$values])->assertStatus(422);
})->with([
    'plain HTTP' => [['url' => 'http://example.com']],
    'no address' => [['url' => 'example']],
    'no event' => [['events' => []]],
    'an unknown event' => [['events' => ['page.exploded']]],
]);

it('does not let an account send elsewhere what it cannot read', function () {
    settingsManager();
    $webhook = webhookFor(['form.message']);
    $values = ['name' => 'CRM', 'url' => WEBHOOK_URL];
    $delivery = app(Webhooks::class)->prepare($webhook, 'form.message', ['id' => 1]);

    $this->postJson('/api/webhooks', [...$values, 'events' => ['form.message']])->assertForbidden();

    foreach (['user.registered', 'item.created', 'article.created', 'comment.created'] as $event) {
        $this->postJson('/api/webhooks', [...$values, 'events' => [$event]])->assertForbidden();
    }

    $this->putJson("/api/webhooks/{$webhook->id}", [...$values, 'events' => ['page.updated']])->assertForbidden();
    $this->getJson("/api/webhooks/{$webhook->id}/secret")->assertForbidden();
    $this->getJson("/api/webhook-deliveries/{$delivery->id}")->assertForbidden();

    settingsManager(PermissionList::MANAGE_FORM_MESSAGES);
    $this->postJson('/api/webhooks', [...$values, 'events' => ['form.message']])->assertCreated();
    $this->getJson("/api/webhook-deliveries/{$delivery->id}")->assertOk();

    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->getJson('/api/webhooks')->assertForbidden();
});

it('forgets what was deleted, and what is old', function () {
    webhookFor(['form.message']);
    $message = messageOfForm();
    FormMessageEvent::dispatch($message->id);
    expect(WebhookDelivery::count())->toBe(1);
    $message->delete();
    expect(WebhookDelivery::count())->toBe(0);

    webhookFor(['item.created', 'item.deleted']);
    $item = ContentModelItem::create(['content_model_id' => ContentModel::create(['name' => 'entry', 'title' => 'Entry'])->id, 'title' => 'Ada', 'content_model_data' => ['index' => ['email' => 'ada@example.com']]]);
    expect(WebhookDelivery::sole()->body)->toContain('ada@example.com');
    $item->delete();
    expect(WebhookDelivery::pluck('event')->all())->toBe(['item.deleted']);
    WebhookDelivery::query()->delete();

    app(Webhooks::class)->prepare(Webhook::first(), 'page.updated', ['id' => 1]);
    $this->travel(16)->days();
    $this->artisan('model:prune', ['--model' => [WebhookDelivery::class]])->assertSuccessful();
    expect(WebhookDelivery::count())->toBe(0);
});
