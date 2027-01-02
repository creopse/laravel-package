<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Helpers\PlainText;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Models\FormMessage;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\FormMessageReceived;
use Creopse\Creopse\Notifications\FormReply;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
});

function formEditor(PermissionList ...$permissions): User
{
    $user = User::factory()->create(['profile_type' => ProfileType::ADMIN->value]);
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions));
    Sanctum::actingAs($user, ['*']);

    return $user;
}

/** @return array<string, mixed> */
function contactForm(array $values = []): array
{
    return [
        'title' => '{"fr":"Nous écrire","en":"Contact us"}',
        'fields' => [
            ['key' => 'name', 'type' => 'text', 'label' => '{"fr":"Nom","en":"Name"}', 'required' => true],
            ['key' => 'email', 'type' => 'email', 'label' => '{"fr":"E-mail","en":"Email"}', 'required' => true, 'width' => 'half'],
            ['key' => 'topic', 'type' => 'select', 'label' => 'Sujet', 'options' => ['{"fr":"Devis","en":"Quote"}', 'Autre']],
            ['key' => 'days', 'type' => 'checkboxes', 'label' => 'Jours', 'options' => ['Lundi', 'Mardi', 'Jeudi']],
            ['key' => 'message', 'type' => 'textarea', 'label' => 'Message'],
            ['key' => 'cv', 'type' => 'file', 'label' => 'CV'],
            ['key' => 'consent', 'type' => 'consent', 'label' => 'J\'accepte', 'required' => true],
        ],
        'settings' => ['successMessage' => 'Merci', 'recipients' => ['sales@example.com']],
        ...$values,
    ];
}

function savedForm(array $settings = [], array $values = []): Form
{
    $form = contactForm();

    return Form::create([
        'name' => 'contact', 'title' => $form['title'], 'fields' => array_map(fn ($field) => ['options' => [], 'required' => false, ...$field], $form['fields']),
        'settings' => ['recipients' => [], ...$settings], ...$values,
    ]);
}

function sendContact($test, array $values = [], array $more = [])
{
    return $test->postJson('/api/site-forms/contact/messages', [
        'values' => ['name' => 'Ada', 'email' => 'ada@example.com', 'consent' => true, ...$values], 'locale' => 'fr', ...$more,
    ]);
}

it('makes a form, whose name does not follow its title', function () {
    formEditor(PermissionList::MANAGE_CONTENT);

    $form = $this->postJson('/api/forms', contactForm())->assertCreated()->json('data');
    expect($form['name'])->toBe('contact-us')
        ->and($form['fields'][1])->toMatchArray(['key' => 'email', 'width' => 'half', 'required' => true])
        ->and($form['settings']['successMessage'])->toBe('Merci')
        ->and($form['isActive'])->toBeTrue();

    $this->putJson("/api/forms/{$form['id']}", contactForm(['title' => 'Autre']))->assertOk()
        ->assertJsonPath('data.name', 'contact-us')->assertJsonPath('data.title', 'Autre');

    expect($this->postJson('/api/forms', contactForm())->json('data.name'))->toBe('contact-us-2');
});

it('can be renamed, and is still found by its former names', function () {
    savedForm();
    formEditor(PermissionList::MANAGE_CONTENT);
    $form = Form::sole();
    $rename = fn (string $name) => $this->putJson("/api/forms/{$form->id}", contactForm(['name' => $name]));

    $rename('quote')->assertOk()->assertJsonPath('data.name', 'quote')->assertJsonPath('data.formerNames', ['contact']);
    $rename('quote-request')->assertOk();
    foreach (['contact', 'quote', 'quote-request'] as $name) {
        $this->getJson("/api/site-forms/{$name}")->assertOk()->assertJsonPath('data.name', 'quote-request');
    }
    sendContact($this)->assertCreated();

    // No other form can take one of its names, given or made from a title
    foreach (['quote', 'quote-request'] as $name) {
        expect($this->postJson('/api/forms', contactForm(['name' => $name]))->assertStatus(422)->json('data'))->toHaveKey('name');
    }
    expect($this->postJson('/api/forms', contactForm(['title' => 'Quote']))->json('data.name'))->toBe('quote-2')
        ->and($this->postJson('/api/forms', contactForm(['name' => 'events']))->json('data.name'))->toBe('events');

    // It can take back one of its own
    $rename('contact')->assertOk()->assertJsonPath('data.formerNames', ['quote', 'quote-request']);
    $form->refresh()->update(['is_active' => false]);
    $this->getJson('/api/site-forms/quote')->assertNotFound();
});

it('refuses a form that could not work', function (array $values) {
    formEditor(PermissionList::MANAGE_CONTENT);

    $this->postJson('/api/forms', contactForm($values))->assertStatus(422);
})->with([
    'a name with spaces' => [['name' => 'Mon formulaire']],
    'no field' => [['fields' => []]],
    'twice the same field' => [['fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A'], ['key' => 'a', 'type' => 'text', 'label' => 'B']]]],
    'a key that changes on the way' => [['fields' => [['key' => 'firstName', 'type' => 'text', 'label' => 'A']]]],
    'an unknown type' => [['fields' => [['key' => 'a', 'type' => 'password', 'label' => 'A']]]],
    'a choice without options' => [['fields' => [['key' => 'a', 'type' => 'select', 'label' => 'A']]]],
    'a label without text' => [['fields' => [['key' => 'a', 'type' => 'text', 'label' => '{"fr":"","en":""}']]]],
    'a wrong recipient' => [['settings' => ['recipients' => ['nobody']]]],
    'an empty answer' => [['settings' => ['replyEnabled' => true]]],
]);

it('gives the visitors what they need, not the recipients', function () {
    savedForm(['recipients' => ['sales@example.com'], 'success_message' => 'Merci']);

    $form = $this->getJson('/api/site-forms/contact')->assertOk()->json('data');
    expect($form['settings'])->toBe(['successMessage' => 'Merci'])->and(json_encode($form))->not->toContain('sales@');

    Form::query()->update(['is_active' => false]);
    $this->getJson('/api/site-forms/contact')->assertNotFound();
    sendContact($this)->assertNotFound();
});

it('keeps a message as it was sent', function () {
    savedForm();

    sendContact($this, ['topic' => 0, 'days' => [0, 2], 'message' => " Bonjour,\r\nAda\n"], ['page' => '/contact?email=a'])->assertCreated();

    $message = FormMessage::sole();
    expect($message->status->value)->toBe('new')->and($message->page)->toBe('/contact')->and($message->locale)->toBe('fr')
        ->and(collect($message->data)->pluck('value', 'key')->all())->toBe([
            'name' => 'Ada', 'email' => 'ada@example.com', 'topic' => '{"fr":"Devis","en":"Quote"}',
            'days' => ['Lundi', 'Jeudi'], 'message' => "Bonjour,\nAda", 'cv' => null, 'consent' => true,
        ]);
});

it('says what is wrong in the language of the visitor', function (array $values, string $field) {
    savedForm();

    $errors = sendContact($this, $values)->assertStatus(422)->json('data');
    expect($errors[$field][0])->not->toContain('accepte');
    expect(array_keys($errors))->toBe([$field])->and(FormMessage::count())->toBe(0);
})->with([
    'missing' => [['name' => ''], 'name'],
    'not an address' => [['email' => 'ada'], 'email'],
    'unknown choice' => [['topic' => 7], 'topic'],
    'no consent' => [['consent' => false], 'consent'],
    'a list for a text' => [['message' => ['a']], 'message'],
]);

it('ignores the robots, and limits the visitors', function () {
    savedForm();

    sendContact($this, [], ['trap' => 'x'])->assertCreated();
    expect(FormMessage::count())->toBe(0);

    foreach (range(1, 9) as $i) {
        sendContact($this)->assertCreated();
    }
    sendContact($this)->assertStatus(429);
});

it('keeps the files out of reach of the public, and deletes them with the message', function () {
    savedForm();
    $send = fn (UploadedFile $file) => $this->post('/api/site-forms/contact/messages', [
        'values' => ['name' => 'Ada', 'email' => 'ada@example.com', 'consent' => '1', 'cv' => $file],
    ], ['Accept' => 'application/json']);

    // A real file: the type of a fake one comes from its name
    $path = tempnam(sys_get_temp_dir(), 'cv');
    file_put_contents($path, '<html><script>1</script></html>');

    $send(UploadedFile::fake()->createWithContent('cv.php', '<?php echo 1;'))->assertStatus(422);
    $send(new UploadedFile($path, 'cv.pdf', null, null, true))->assertStatus(422);
    $send(UploadedFile::fake()->createWithContent('My cv.pdf', "%PDF-1.4\ntest"))->assertCreated();

    $message = FormMessage::sole();
    $path = $message->data[5]['value']['path'];
    Storage::disk('local')->assertExists($path);

    $url = "/api/form-messages/{$message->id}/files/cv";
    $this->getJson($url)->assertUnauthorized();

    formEditor(PermissionList::MANAGE_FORM_MESSAGES);
    $this->get($url)->assertOk()->assertDownload('My cv.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->getJson("/api/form-messages/{$message->id}/files/name")->assertNotFound();
    expect(json_encode($this->getJson("/api/form-messages/{$message->id}")->json('data')))->toContain('My cv.pdf')->not->toContain('creopse-forms');

    $this->postJson('/api/form-messages/delete', ['ids' => [$message->id]])->assertOk();
    Storage::disk('local')->assertMissing($path);
});

it('tells the accounts that read the messages, and the addresses of the form', function () {
    $reader = formEditor(PermissionList::MANAGE_FORM_MESSAGES);
    $reader->update(['preferences' => ['email_notif_enabled' => 1]]);
    $other = formEditor(PermissionList::MANAGE_CONTENT);
    $form = savedForm();

    sendContact($this)->assertCreated();
    Notification::assertSentTo($reader, FormMessageReceived::class, fn ($notification, $channels) => $channels === ['mail', 'database']);
    Notification::assertNotSentTo($other, FormMessageReceived::class);

    Notification::fake();
    $form->update(['settings' => ['recipients' => ['sales@example.com']]]);
    sendContact($this, ['message' => "[click](https://evil.test)\n<b>x</b>"])->assertCreated();

    Notification::assertSentTo($reader, FormMessageReceived::class, fn ($notification, $channels) => $channels === ['database']);
    Notification::assertSentTo(new AnonymousNotifiable, FormMessageReceived::class, function ($notification, $channels, $notifiable) {
        $mail = $notification->toMail($notifiable);
        $html = (string) $mail->render();

        return $notifiable->routes['mail'] === 'sales@example.com'
            && ! str_contains($html, 'href="https://evil.test"') && ! str_contains($html, '<b>x</b>')
            && str_contains(html_entity_decode($html), '[click](https://evil.test)');
    });
});

it('leads an answer to the visitor only, and not to the address of the site', function () {
    config(['mail.default' => 'array', 'mail.reply_to' => ['address' => 'noreply@example.com', 'name' => 'Site']]);
    Mail::purge();
    savedForm();
    sendContact($this)->assertCreated();

    app(MailChannel::class)->send((new AnonymousNotifiable)->route('mail', 'sales@example.com'), new FormMessageReceived(FormMessage::sole()));

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect(array_map(fn ($address) => $address->getAddress(), $sent->getReplyTo()))->toBe(['ada@example.com']);
});

it('answers the visitor once an hour, in their language', function () {
    savedForm(['reply_enabled' => true, 'reply_subject' => '{"fr":"Bien reçu","en":"Received"}', 'reply_message' => '{"fr":"Merci !","en":"Thank you!"}']);

    sendContact($this, [], ['locale' => 'en'])->assertCreated();
    sendContact($this, [], ['locale' => 'en'])->assertCreated();

    Notification::assertSentOnDemandTimes(FormReply::class, 1);
    Notification::assertSentOnDemand(FormReply::class, fn ($notification, $channels, $notifiable) => $notification->locale === 'en' && $notifiable->routes['mail'] === 'ada@example.com');

    app()->setLocale('en');
    expect((new FormReply(Form::sole()))->toMail(new AnonymousNotifiable)->subject)->toBe('Received');
});

it('sorts, searches and follows the messages', function () {
    $form = savedForm();
    foreach (['Ada', 'Zoé', 'Robot'] as $name) {
        sendContact($this, ['name' => $name])->assertCreated();
    }
    [$ada, $zoe, $robot] = FormMessage::orderBy('id')->pluck('id')->all();
    formEditor(PermissionList::MANAGE_FORM_MESSAGES);
    $ids = fn (string $query = '') => array_column($this->getJson("/api/form-messages?{$query}")->assertOk()->json('data.items'), 'id');

    $this->putJson('/api/form-messages', ['ids' => [$robot], 'status' => 'spam'])->assertOk();
    $this->putJson("/api/form-messages/{$ada}", ['status' => 'done', 'note' => 'Called back'])->assertOk()->assertJsonPath('data.status', 'done');
    $this->putJson("/api/form-messages/{$ada}", ['status' => 'x'])->assertStatus(422);

    expect($ids())->toBe([$zoe, $ada])
        ->and($ids('status=spam'))->toBe([$robot])
        ->and($ids('status=new'))->toBe([$zoe])
        ->and($ids('query=zoé'))->toBe([$zoe])
        ->and($ids('query=nom'))->toBe([])
        ->and($ids('query=called'))->toBe([$ada])
        ->and($ids('query=%25'))->toBe([])
        ->and($ids('formId='.($form->id + 1)))->toBe([])
        ->and($ids('from='.now()->addDay()->format('Y-m-d')))->toBe([]);

    expect($this->getJson('/api/forms')->json('data.0'))->toMatchArray(['messagesCount' => 3, 'newMessagesCount' => 1]);
});

it('exports the messages for a spreadsheet, without running what they hold', function () {
    $form = savedForm();
    sendContact($this, ['name' => '=1+1', 'topic' => 0, 'days' => [0, 1]])->assertCreated();
    // The field is gone since, the message still has it
    $form->update(['fields' => array_values(array_filter($form->fields, fn ($field) => $field['key'] !== 'days'))]);
    formEditor(PermissionList::MANAGE_FORM_MESSAGES);

    $csv = $this->get("/api/forms/{$form->id}/export?language=en")->assertOk()->streamedContent();
    $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(substr($csv, 3))));

    expect(substr($csv, 0, 3))->toBe("\u{FEFF}")
        ->and($rows[0])->toBe(['Received on', 'Status', 'Name', 'Email', 'Sujet', 'Message', 'CV', "J'accepte", 'Jours', 'Note'])
        ->and(array_slice($rows[1], 1))->toBe(['New', "'=1+1", 'ada@example.com', 'Quote', '', '', 'Yes', 'Lundi, Mardi', '']);
});

it('forgets the messages when the form says so', function () {
    $form = savedForm(['keep_days' => 30]);
    $other = Form::create(['name' => 'other', 'title' => 'Other', 'fields' => $form->fields, 'settings' => []]);
    foreach ([$form, $other] as $owner) {
        foreach ([40, 10] as $days) {
            FormMessage::create(['form_id' => $owner->id, 'data' => []])->forceFill(['created_at' => now()->subDays($days)])->save();
        }
    }

    $this->artisan('model:prune', ['--model' => [FormMessage::class]])->assertSuccessful();

    expect($form->messages()->count())->toBe(1)->and($other->messages()->count())->toBe(2);
});

it('keeps the messages for those who have the permission', function () {
    $form = savedForm();
    sendContact($this)->assertCreated();
    formEditor(PermissionList::MANAGE_CONTENT);
    $message = FormMessage::sole();

    foreach ([['get', '/api/form-messages'], ['get', "/api/form-messages/{$message->id}"], ['get', "/api/forms/{$form->id}/export"], ['post', '/api/form-messages/delete'], ['put', '/api/form-messages']] as [$method, $uri]) {
        $this->json($method, $uri)->assertForbidden();
    }
    expect($this->getJson('/api/forms')->assertOk()->json('data.0'))->not->toHaveKey('messagesCount');
    $this->deleteJson("/api/forms/{$form->id}")->assertForbidden();

    formEditor(PermissionList::MANAGE_FORM_MESSAGES);
    $this->postJson('/api/forms', contactForm())->assertForbidden();

    formEditor(PermissionList::MANAGE_CONTENT, PermissionList::MANAGE_FORM_MESSAGES);
    $this->deleteJson("/api/forms/{$form->id}")->assertOk();
    expect(FormMessage::count())->toBe(0);
});

it('no longer asks a hidden field, and keeps what was sent with it', function () {
    $form = savedForm();
    sendContact($this, ['message' => 'Before'])->assertCreated();
    formEditor(PermissionList::MANAGE_CONTENT, PermissionList::MANAGE_FORM_MESSAGES);

    $fields = array_map(fn ($field) => [...$field, 'hidden' => in_array($field['key'], ['message', 'consent'], true)], contactForm()['fields']);
    $saved = $this->putJson("/api/forms/{$form->id}", contactForm(['fields' => $fields]))->assertOk()->json('data.fields');
    expect(collect($saved)->where('hidden', true)->pluck('key')->all())->toBe(['message', 'consent']);

    $shown = $this->getJson('/api/site-forms/contact')->json('data.fields');
    expect(array_column($shown, 'key'))->toBe(['name', 'email', 'topic', 'days', 'cv'])
        ->and($shown[0])->not->toHaveKey('hidden');

    // Required or not, it is neither asked nor kept
    sendContact($this, ['message' => 'Sent anyway', 'consent' => null])->assertCreated();
    expect(array_column(FormMessage::latest('id')->first()->data, 'key'))->not->toContain('message', 'consent');
    expect($this->get("/api/forms/{$form->id}/export?language=fr")->streamedContent())->toContain('Before')->not->toContain('Sent anyway');

    $this->putJson("/api/forms/{$form->id}", contactForm(['fields' => array_map(fn ($field) => [...$field, 'hidden' => true], $fields)]))->assertStatus(422);
});

it('brings a section to show a form in a page', function () {
    expect(Section::where('name', 'SiteForm')->sole()->data_structure['index'][0]['type'])->toBe('form');
});

it('writes what a visitor sent as a plain text in the mails', function () {
    expect(PlainText::toMail("# A & <b>\n\"é\" [x](y)"))->toBe('&#35; A &#38; &#60;b&#62;<br>&quot;é&quot; &#91;x&#93;&#40;y&#41;');
});
