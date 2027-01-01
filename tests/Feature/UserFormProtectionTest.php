<?php

use Creopse\Creopse\CreopseServiceProvider;
use Creopse\Creopse\Enums\ContentModel\AccessScope;
use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Events\Content\UserEntryEvent;
use Creopse\Creopse\Listeners\ContentSubscriber;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

const FORM_FIELDS = [
    ['key' => 'name', 'type' => 'text', 'label' => '{"en":"Full name","fr":"Nom complet"}', 'required' => true],
    ['key' => 'email', 'type' => 'text', 'label' => '{"en":"E-mail"}', 'required' => true],
    ['key' => 'howHeard', 'type' => 'textarea', 'label' => '{}', 'required' => false],
    ['key' => 'headcount', 'type' => 'number', 'label' => '{}', 'required' => false],
    ['key' => 'domain', 'type' => 'single-select', 'label' => '{}', 'required' => false, 'options' => [['value' => 'a', 'label' => 'A']]],
    ['key' => 'consent', 'type' => 'checkbox', 'label' => '{}', 'required' => true],
];

beforeEach(function () {
    $this->form = ContentModel::create([
        'name' => 'contact',
        'title' => 'Contact',
        'access_scope' => AccessScope::USER_EDITABLE->value,
        'data_structure' => ['index' => FORM_FIELDS],
    ]);
});

function sendForm(array $fields = [], array $request = [])
{
    return test()->postJson('/api/content-model/user-items', [
        'title' => '',
        'contentModelId' => 'contact',
        'contentModelData' => ['index' => ['name' => 'Ann', 'email' => 'ann@example.com', 'consent' => true, ...$fields]],
        ...$request,
    ]);
}

it('notifies the admins once, even when the site also registers the listener', function (bool $registered) {
    if ($registered) {
        Event::forget(UserEntryEvent::class);
        Event::subscribe(ContentSubscriber::class);
        (new ReflectionMethod(CreopseServiceProvider::class, 'notifyOfForms'))->invoke(new CreopseServiceProvider(app()));
    }

    $admin = User::factory()->create();
    $admin->forceFill(['profile_type' => ProfileType::ADMIN->value])->save();
    User::factory()->create();

    sendForm()->assertCreated();

    expect(DB::table('notifications')->pluck('notifiable_id')->all())->toEqual([$admin->id]);
})->with([false, true]);

it('keeps the form when the notification fails', function () {
    Event::listen(UserEntryEvent::class, fn () => throw new RuntimeException('No mail server'));

    sendForm()->assertCreated();
    expect(ContentModelItem::count())->toBe(1);
});

it('tells the errors in the language of the visitor', function () {
    $message = fn () => sendForm(['name' => ''])->json('data.name.0');

    expect($message())->toContain('Full name');

    $this->withHeaders(['Accept-Language' => 'fr-FR,fr;q=0.9,en;q=0.8']);
    expect($message())->toContain('Nom complet')
        ->and(app()->getLocale())->toBe('en');

    Sanctum::actingAs(User::factory()->create(['preferences' => ['locale' => 'en']]), ['*']);
    expect($message())->toContain('Full name');
});

it('accepts what the forms of the sites send', function (array $fields) {
    Event::fake([UserEntryEvent::class]);

    sendForm($fields)->assertCreated();

    expect(ContentModelItem::count())->toBe(1);
    Event::assertDispatched(UserEntryEvent::class);
})->with([
    'the required fields only' => [[]],
    'empty optional fields' => [['howHeard' => '', 'headcount' => null, 'domain' => '']],
    'a number as a text' => [['headcount' => '12', 'howHeard' => 5]],
    'a field that is not declared' => [['kuraStatus' => 'confirmed', 'event' => ['id' => 3]]],
    'a value missing from the options' => [['domain' => 'other']],
]);

it('refuses a wrong field and names it', function (array $fields, string $key) {
    Event::fake([UserEntryEvent::class]);

    $response = sendForm($fields)->assertUnprocessable()->assertJsonPath('errorCode', 'form/invalid_data');

    expect(array_keys($response->json('data')))->toBe([$key])
        ->and(ContentModelItem::count())->toBe(0);
    Event::assertNotDispatched(UserEntryEvent::class);
})->with([
    'missing' => [['name' => '  '], 'name'],
    'not accepted' => [['consent' => false], 'consent'],
    'not an address' => [['email' => 'ann'], 'email'],
    'not a number' => [['headcount' => 'many'], 'headcount'],
    'a list in a text' => [['howHeard' => ['a']], 'howHeard'],
    'a list in a choice' => [['domain' => ['a']], 'domain'],
]);

it('uses the label of the field in the message', function () {
    expect(sendForm(['name' => ''])->json('data.name.0'))->toContain('Full name');
});

it('reads the structures that have no index', function () {
    $this->form->update(['data_structure' => FORM_FIELDS]);

    sendForm()->assertCreated();
    sendForm(['email' => 'ann'])->assertUnprocessable();
});

it('can leave the required fields to the site', function () {
    config(['creopse.forms.check_required' => false]);

    sendForm(['name' => '', 'consent' => false])->assertCreated();
});

it('refuses an empty form, a huge one and a malformed one', function () {
    $this->form->update(['data_structure' => null]);

    sendForm(request: ['contentModelData' => ['index' => ['message' => ' ', 'privacy' => false]]])->assertUnprocessable();
    sendForm(['message' => str_repeat('a', 257 * 1024)])->assertUnprocessable();
    sendForm(request: ['contentModelData' => 'text'])->assertUnprocessable();
    sendForm(request: ['title' => str_repeat('a', 256)])->assertUnprocessable();
    sendForm(request: ['title' => 'Vote', 'contentModelData' => ['index' => []]])->assertCreated();
});

it('ignores a robot without telling it', function () {
    Event::fake([UserEntryEvent::class]);

    sendForm(request: ['trap' => 'https://spam.example'])->assertCreated();

    expect(ContentModelItem::count())->toBe(0);
    Event::assertNotDispatched(UserEntryEvent::class);

    sendForm(request: ['trap' => ''])->assertCreated();
    expect(ContentModelItem::count())->toBe(1);
});

it('limits the forms of a visitor, not those of the others', function () {
    config(['creopse.forms.per_minute' => 2]);

    sendForm()->assertCreated();
    sendForm()->assertCreated();
    sendForm()->assertTooManyRequests();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
    sendForm()->assertCreated();
});

it('limits by hour, and 0 removes the limits', function () {
    config(['creopse.forms.per_minute' => 0, 'creopse.forms.per_hour' => 1]);
    sendForm()->assertCreated();
    sendForm()->assertTooManyRequests();

    config(['creopse.forms.per_hour' => 0]);
    sendForm()->assertCreated();
});

it('checks the changes of a submitted item too', function () {
    Sanctum::actingAs($user = User::factory()->create(), ['*']);
    $item = ContentModelItem::create([
        'content_model_id' => $this->form->id,
        'title' => 'A',
        'content_model_data' => ['index' => []],
        'created_by_type' => ItemCreatorType::USER->value,
        'created_by' => $user->id,
    ]);
    $url = "/api/content-model/user-items/{$item->id}";

    $this->putJson($url, ['title' => 'B'])->assertOk();
    $this->putJson($url, ['contentModelData' => ['index' => ['email' => 'ann']]])->assertUnprocessable();
});

it('counts the comments of the news too', function () {
    config(['creopse.forms.per_minute' => 1]);

    $this->postJson('/api/news-comments', []);
    $this->postJson('/api/news-comments', [])->assertTooManyRequests();
});
