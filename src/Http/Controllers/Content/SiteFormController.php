<?php

namespace Creopse\Creopse\Http\Controllers\Content;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Events\Content\FormMessageEvent;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Models\FormMessage;
use Creopse\Creopse\Services\FormFields;
use Creopse\Creopse\Services\SiteLanguages;
use Creopse\Creopse\Traits\FindsVisitorLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The forms, for the visitors of the site.
 */
class SiteFormController extends Controller
{
    use FindsVisitorLocale;

    public function show(string $name)
    {
        return $this->sendResponse($this->formOf($name)->toSite());
    }

    public function store(Request $request, string $name)
    {
        $form = $this->formOf($name);

        if ($request->filled('trap')) {
            Log::info('A form filled by a robot was ignored', ['form' => $form->name]);

            // A robot that is refused tries again in another way
            return $this->thank();
        }

        $locale = $request->input('locale');
        $locale = in_array($locale, SiteLanguages::AVAILABLE, true) ? $locale : $this->visitorLocale($request);
        $values = [
            ...(is_array($sent = $request->input('values')) ? $sent : []),
            ...(is_array($files = $request->file('values')) ? $files : []),
        ];

        // The errors are for the visitor. What follows keeps the language of the site.
        $siteLocale = app()->getLocale();
        app()->setLocale($locale);

        try {
            $errors = FormFields::check($form, $values)->errors();

            if ($errors->isEmpty() && $this->isBlank($form, $values)) {
                $errors->add('form', __('creopse::forms.empty'));
            }
        } finally {
            app()->setLocale($siteLocale);
        }

        if ($errors->isNotEmpty()) {
            return $this->sendResponse($errors, ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Form refused', ResponseErrorCode::FORM_INVALID_DATA);
        }

        $message = FormMessage::create([
            'form_id' => $form->id,
            'data' => FormFields::keep($form, $values),
            'locale' => $locale,
            'page' => $this->pageOf($request),
        ]);

        // The message is saved: a mail server that does not answer is no reason
        // to tell the visitor that it failed
        rescue(fn () => event(new FormMessageEvent($message->id)));

        return $this->thank();
    }

    private function formOf(string $name): Form
    {
        $form = Form::findByName($name);
        abort_unless((bool) $form?->is_active, 404);

        return $form;
    }

    private function thank()
    {
        return $this->sendResponse(null, ResponseStatusCode::CREATED, 'Message sent successfully');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function isBlank(Form $form, array $values): bool
    {
        return collect($form->shownFields())->every(
            fn (array $field) => $field['type'] === 'consent' || blank($values[$field['key']] ?? null)
        );
    }

    /**
     * Without its parameters, which can hold personal data.
     */
    private function pageOf(Request $request): ?string
    {
        $page = $request->input('page');
        $path = is_string($page) ? (string) strtok($page, '?#') : '';

        return str_starts_with($path, '/') ? mb_substr($path, 0, 500) : null;
    }
}
