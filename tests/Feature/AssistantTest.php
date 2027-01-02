<?php

use Creopse\Creopse\Enums\MediaFileType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\AssistantRequest;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\Assistant\Assistant;
use Creopse\Creopse\Services\Assistant\AssistantSettings;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

function signInToAssistant(PermissionList ...$permissions): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions));
    Sanctum::actingAs($user, ['*']);

    return $user;
}

/**
 * Claude, without the network.
 */
function fakeClaude(Response|ConnectException ...$answers): MockHandler
{
    $handler = new MockHandler($answers);
    app()->bind(Assistant::class, fn () => new Assistant($handler));

    return $handler;
}

/**
 * @param  array<string, mixed>|string  $answer
 */
function claudeSays(array|string $answer, string $stopReason = 'end_turn', int $input = 1000, int $output = 200): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-6',
        'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'abc'],
            ['type' => 'text', 'text' => is_string($answer) ? $answer : json_encode($answer), 'citations' => null],
        ],
        'stop_reason' => $stopReason,
        'stop_sequence' => null,
        'usage' => ['input_tokens' => $input, 'output_tokens' => $output, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
    ]));
}

function claudeRefuses(int $status, string $type, string $message = 'No'): Response
{
    return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode([
        'type' => 'error', 'error' => ['type' => $type, 'message' => $message],
    ]));
}

/**
 * @return array<string, mixed>
 */
function sentToClaude(MockHandler $claude): array
{
    return json_decode((string) $claude->getLastRequest()?->getBody(), true);
}

function anImage(string $name = 'photo.png', int $width = 2000, int $height = 1000): MediaFile
{
    Storage::fake('public');
    $path = UploadedFile::fake()->image($name, $width, $height)->store('media', 'public');

    return MediaFile::create(['name' => $name, 'path' => $path, 'size' => 10, 'type' => MediaFileType::IMAGE->value, 'mime_type' => 'image/png', 'extension' => 'png']);
}

beforeEach(fn () => AssistantSettings::saveKey('sk-test'));

it('proposes the alternative text of an image, without saving it', function () {
    $user = signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::UPLOAD_MEDIA);
    $claude = fakeClaude(claudeSays(['fr' => ' Un pont <b>rouge</b> ', 'en' => 'A red bridge']));
    $image = anImage();

    $this->postJson("/api/assistant/media-files/{$image->id}/alt")->assertOk()
        ->assertJsonPath('data.alt', ['fr' => 'Un pont rouge', 'en' => 'A red bridge']);

    $sent = sentToClaude($claude);
    $source = $sent['messages'][0]['content'][0]['source'];

    expect($image->refresh()->alt)->toBeNull()
        ->and($claude->getLastRequest()->getHeaderLine('Authorization'))->toBe('Bearer sk-test')
        ->and($sent['model'])->toBe('claude-opus-5-6')
        ->and($sent['output_config']['effort'])->toBe('low')
        ->and($sent['output_config']['format']['schema']['required'])->toBe(['fr', 'en'])
        ->and($source['media_type'])->toBe('image/jpeg')
        // Made smaller: its size is its price
        ->and(array_slice(getimagesizefromstring(base64_decode($source['data'])), 0, 2))->toBe([1000, 500]);

    // 1000 tokens at $4 and 200 at $20, by million
    $request = AssistantRequest::sole();
    expect($request->cost)->toBe(0.008)
        ->and($request->user_id)->toBe($user->id)
        ->and($request->task)->toBe('alt');
});

it('refuses a file whose image cannot be read, without paying', function (string $name, MediaFileType $type) {
    signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::UPLOAD_MEDIA);
    $claude = fakeClaude();
    Storage::fake('public')->put("media/$name", '<svg xmlns="http://www.w3.org/2000/svg"/>');
    $file = MediaFile::create(['name' => $name, 'path' => "media/$name", 'size' => 10, 'type' => $type->value, 'mime_type' => 'x', 'extension' => 'x']);

    $this->postJson("/api/assistant/media-files/{$file->id}/alt")->assertStatus(422)->assertJsonPath('errorCode', 'assistant/image_not_read');
    expect($claude->getLastRequest())->toBeNull();
})->with([
    'a drawing' => ['logo.svg', MediaFileType::IMAGE],
    'a document' => ['notice.pdf', MediaFileType::DOCUMENT],
]);

it('proposes the title and the description of a page from what it shows', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::MANAGE_CONTENT);
    $claude = fakeClaude(claudeSays(['title' => ['fr' => 'Nos gâteaux', 'en' => 'Our cakes'], 'description' => ['fr' => 'Des gâteaux.', 'en' => 'Cakes.']]));

    AppInformation::updateOrCreate(['key' => 'name'], ['value' => 'Chez Ama']);
    $page = Page::create(['name' => 'cakes', 'title' => '{"fr":"Nos gâteaux","en":"Our cakes"}']);
    $other = Page::create(['name' => 'other', 'title' => 'Other']);
    [$banner, $hidden, $shared] = array_map(fn ($name) => Section::create(['name' => $name, 'title' => $name]), ['Banner', 'Hidden', 'Shared']);

    $page->sections()->attach($banner->id, ['link_id' => 'a', 'data_source_page_id' => $page->id, 'data_source_link_id' => 'a', 'data' => ['index' => [
        'text' => '{"fr":"<p>Des gâteaux<br>faits &agrave; la main</p>","en":"Hand made cakes"}',
        'image' => 'media/a cake.png', 'link' => 'https://example.com/a b', 'color' => '#ffffff',
    ], 'related' => [['label' => 'Livraison le samedi']]]]);
    $page->sections()->attach($hidden->id, ['link_id' => 'b', 'data_source_page_id' => $page->id, 'data_source_link_id' => 'b', 'data' => ['index' => ['text' => 'Ce texte est masqué']]]);
    $page->sections()->attach($shared->id, ['link_id' => 'c', 'data_source_page_id' => $other->id, 'data_source_link_id' => 'c', 'data' => ['index' => ['text' => 'Un ancien texte']]]);
    $other->sections()->attach($shared->id, ['link_id' => 'c', 'data_source_page_id' => $other->id, 'data_source_link_id' => 'c', 'data' => ['index' => ['text' => 'Le texte partagé']]]);
    $page->update(['sections_order' => ['shared__c', 'banner__a', 'hidden__b'], 'sections_disabled' => ['hidden__b']]);

    $this->postJson("/api/assistant/pages/{$page->slug}/seo")->assertOk()
        ->assertJsonPath('data.title.fr', 'Nos gâteaux')->assertJsonPath('data.description.en', 'Cakes.');

    $text = sentToClaude($claude)['messages'][0]['content'][0]['text'];

    expect($text)->toContain('Name of the site: Chez Ama')
        ->toContain("<page language=\"fr\">\nNos gâteaux\nLe texte partagé\nDes gâteaux faits à la main\nLivraison le samedi\n</page>")
        ->toContain('Hand made cakes')
        ->not->toContain('masqué')->not->toContain('ancien')->not->toContain('#ffffff')->not->toContain('example.com')
        ->and($page->refresh()->seo)->toBeNull();
});

it('has nothing to propose for an empty page', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::MANAGE_CONTENT);
    $claude = fakeClaude();
    $page = Page::create(['name' => 'empty', 'title' => '{"fr":"","en":""}']);

    $this->postJson("/api/assistant/pages/{$page->slug}/seo")->assertStatus(422)->assertJsonPath('errorCode', 'assistant/no_text');
    expect($claude->getLastRequest())->toBeNull();
});

it('needs its own permission, and that of what the text is for', function (array $permissions) {
    signInToAssistant(...$permissions);
    fakeClaude();
    $image = anImage();
    $page = Page::create(['name' => 'home', 'title' => 'Home page']);

    $this->postJson("/api/assistant/media-files/{$image->id}/alt")->assertForbidden();
    $this->postJson("/api/assistant/pages/{$page->slug}/seo")->assertForbidden();
})->with([
    'an account of the site' => [[]],
    'without the one of the assistant' => [[PermissionList::UPLOAD_MEDIA, PermissionList::MANAGE_CONTENT]],
    'with that one only' => [[PermissionList::USE_ASSISTANT]],
]);

it('stops at the limit of the month', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::UPLOAD_MEDIA);
    AssistantSettings::saveChoices('claude-opus-5-6', 1);
    $image = anImage();
    $spend = fn (float $cost, $when) => AssistantRequest::forceCreate(['task' => 'alt', 'model' => 'x', 'input_tokens' => 1, 'output_tokens' => 1, 'cost' => $cost, 'created_at' => $when]);

    $spend(5, now()->startOfMonth()->subDay());
    $spend(0.999, now());
    fakeClaude(claudeSays(['fr' => 'Un', 'en' => 'A']));
    $this->postJson("/api/assistant/media-files/{$image->id}/alt")->assertOk();

    fakeClaude();
    $this->postJson("/api/assistant/media-files/{$image->id}/alt")->assertStatus(503)->assertJsonPath('errorCode', 'assistant/limit_reached');
});

it('proposes another version of a text', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT);
    $claude = fakeClaude(claudeSays(['text' => "\n<p>Nous ouvrons <a data-k=\"0\">lundi</a>.</p>\n"]), claudeSays(['text' => 'Ouverture lundi']));

    $this->postJson('/api/assistant/write', ['text' => '<p>Nous ouvron <a data-k="0">lundi</a>.</p>', 'action' => 'correct', 'html' => true])
        ->assertOk()->assertExactJson(['data' => ['text' => '<p>Nous ouvrons <a data-k="0">lundi</a>.</p>']]);

    $sent = sentToClaude($claude);
    expect($sent['system'])->toContain('Correct the spelling')->toContain('The text is HTML')
        ->and($sent['messages'][0]['content'][0]['text'])->toBe("<text>\n<p>Nous ouvron <a data-k=\"0\">lundi</a>.</p>\n</text>");

    $this->postJson('/api/assistant/write', ['text' => 'Nous ouvrons lundi', 'action' => 'shorten', 'previous' => 'Lundi'])
        ->assertOk()->assertJsonPath('data.text', 'Ouverture lundi');

    $sent = sentToClaude($claude);
    expect($sent['system'])->toContain('half the length')->not->toContain('HTML')
        ->and($sent['messages'][0]['content'][0]['text'])->toContain("<previous>\nLundi\n</previous>")
        ->and(AssistantRequest::pluck('task')->all())->toBe(['write', 'write']);
});

it('refuses a text that it cannot rework, without paying', function (array $data) {
    signInToAssistant(PermissionList::USE_ASSISTANT);
    $claude = fakeClaude();

    $this->postJson('/api/assistant/write', ['text' => 'Bonjour', 'action' => 'correct', ...$data])->assertStatus(422);
    expect($claude->getLastRequest())->toBeNull();
})->with([[['text' => ' ']], [['text' => str_repeat('a', 10001)]], [['action' => 'translate']]]);

it('gives no empty version, nor one to an account of the site', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT);
    fakeClaude(claudeSays(['text' => ' ']));
    $this->postJson('/api/assistant/write', ['text' => 'Bonjour', 'action' => 'warm'])->assertStatus(503)->assertJsonPath('errorCode', 'assistant/failed');

    signInToAssistant(PermissionList::MANAGE_CONTENT);
    $this->postJson('/api/assistant/write', ['text' => 'Bonjour', 'action' => 'warm'])->assertForbidden();
});

it('estimates the price of an image from the last ones', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT);
    $estimate = fn () => $this->getJson('/api/assistant/alt-estimate')->assertOk()->json('data');
    $spend = fn (string $task, string $model, float $cost) => AssistantRequest::create(['task' => $task, 'model' => $model, 'input_tokens' => 1, 'output_tokens' => 1, 'cost' => $cost]);

    // 1600 tokens at $4 and 350 at $20, by million
    expect($estimate())->toEqual(['perImage' => 0.0134, 'remaining' => 10]);

    $spend('alt', 'claude-opus-5-6', 0.01);
    $spend('alt', 'claude-opus-5-6', 0.02);
    $spend('alt', 'claude-haiku-5-5', 0.5);
    $spend('seo', 'claude-opus-5-6', 0.5);
    expect($estimate())->toEqual(['perImage' => 0.015, 'remaining' => 8.97]);

    $spend('seo', 'claude-opus-5-6', 20);
    expect($estimate()['remaining'])->toEqual(0);

    signInToAssistant(PermissionList::UPLOAD_MEDIA);
    $this->getJson('/api/assistant/alt-estimate')->assertForbidden();
});

it('tells why it gave no text', function (Closure $answer, int $status, string $code, int $paid) {
    signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::UPLOAD_MEDIA);
    $image = anImage();
    fakeClaude($answer());

    $this->postJson("/api/assistant/media-files/{$image->id}/alt")->assertStatus($status)->assertJsonPath('errorCode', "assistant/$code");
    expect(AssistantRequest::count())->toBe($paid);
})->with([
    'a wrong key' => [fn () => claudeRefuses(401, 'authentication_error'), 503, 'key_refused', 0],
    'no credit' => [fn () => claudeRefuses(400, 'invalid_request_error', 'Your credit balance is too low'), 503, 'no_credit', 0],
    'no credit, by its code' => [fn () => claudeRefuses(402, 'billing_error'), 503, 'no_credit', 0],
    'too many requests' => [fn () => claudeRefuses(429, 'rate_limit_error'), 503, 'busy', 0],
    'overloaded' => [fn () => claudeRefuses(529, 'overloaded_error'), 503, 'busy', 0],
    'a wrong request' => [fn () => claudeRefuses(400, 'invalid_request_error'), 503, 'failed', 0],
    'no network' => [fn () => new ConnectException('Timed out', new Request('POST', '/')), 503, 'unreachable', 0],
    'a refusal' => [fn () => claudeSays('', 'refusal'), 422, 'refused', 1],
    'an answer cut short' => [fn () => claudeSays('{"fr": "Un', 'max_tokens'), 503, 'failed', 1],
    'another shape' => [fn () => claudeSays('Sorry', 'schema_enforcement_failed'), 503, 'failed', 1],
]);

it('is not available without a key', function () {
    signInToAssistant(PermissionList::USE_ASSISTANT, PermissionList::UPLOAD_MEDIA);
    AssistantSettings::saveKey(null);
    fakeClaude();

    $this->postJson('/api/assistant/media-files/'.anImage()->id.'/alt')->assertStatus(503)->assertJsonPath('errorCode', 'assistant/not_configured');
});

it('checks a key before saving it, and never gives it back', function () {
    signInToAssistant(PermissionList::MANAGE_APP_SETTINGS);
    $choices = ['model' => 'claude-haiku-5-5', 'monthlyLimit' => 25];

    fakeClaude(claudeRefuses(401, 'authentication_error'));
    $this->putJson('/api/assistant/settings', ['apiKey' => 'sk-wrong', ...$choices])->assertStatus(503)->assertJsonPath('errorCode', 'assistant/key_refused');
    expect(AssistantSettings::key())->toBe('sk-test')->and(AssistantSettings::limit())->toBe(10);

    $claude = fakeClaude(new Response(200, ['Content-Type' => 'application/json'], '{"id":"claude-haiku-5-5","type":"model","display_name":"Claude Haiku 5.5","created_at":"2026-10-01T00:00:00Z"}'));
    $answer = $this->putJson('/api/assistant/settings', ['apiKey' => 'sk-new', ...$choices])->assertOk();

    expect($claude->getLastRequest()->getUri()->getPath())->toBe('/v1/models/claude-haiku-5-5')
        ->and(AssistantSettings::key())->toBe('sk-new')
        ->and($answer->json('data'))->toMatchArray(['hasKey' => true, 'model' => 'claude-haiku-5-5', 'monthlyLimit' => 25, 'spent' => 0])
        ->and($answer->getContent())->not->toContain('sk-new')
        // Nor in the database as it is
        ->and(AppSetting::where('key', 'assistant.apiKey')->value('value'))->not->toContain('sk-new');

    // Without a key, it stays; an empty one removes it
    $this->putJson('/api/assistant/settings', $choices)->assertOk()->assertJsonPath('data.hasKey', true);
    $this->putJson('/api/assistant/settings', ['apiKey' => null, ...$choices])->assertOk()->assertJsonPath('data.hasKey', false);
});

it('refuses wrong settings', function (array $wrong) {
    signInToAssistant(PermissionList::MANAGE_APP_SETTINGS);

    $this->putJson('/api/assistant/settings', ['model' => 'claude-opus-5-6', 'monthlyLimit' => 10, ...$wrong])->assertStatus(422);
})->with([[['model' => 'gpt']], [['monthlyLimit' => 0]], [['monthlyLimit' => 5000]], [['apiKey' => "sk\nX-Other: 1"]]]);

it('keeps its settings out of those of the panel', function () {
    $user = signInToAssistant(PermissionList::MANAGE_APP_SETTINGS);
    $keys = fn () => collect($this->getJson('/api/app-settings')->assertOk()->json('data'))->pluck('value', 'key')->filter(fn ($value, $key) => str_starts_with($key, 'assistant.'))->all();

    expect($keys())->toBe([]);

    $user->givePermissionTo(PermissionList::USE_ASSISTANT->value);
    expect($keys())->toBe(['assistant.available' => '1']);

    $this->putJson('/api/app-settings', ['assistant.apiKey' => 'x', 'assistant.monthlyLimit' => '900'])->assertOk();
    expect(AssistantSettings::key())->toBe('sk-test')->and(AssistantSettings::limit())->toBe(10);

    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->getJson('/api/assistant/settings')->assertForbidden();
});

it('asks for the key again when the site has another APP_KEY', function () {
    AppSetting::where('key', 'assistant.apiKey')->update(['value' => 'from another site']);

    expect(AssistantSettings::key())->toBeNull();
});
