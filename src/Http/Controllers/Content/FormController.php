<?php

namespace Creopse\Creopse\Http\Controllers\Content;

use Creopse\Creopse\Enums\FormMessageStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Services\FormFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class FormController extends Controller
{
    private const SETTINGS = ['submit_label', 'success_message', 'recipients', 'reply_enabled', 'reply_subject', 'reply_message', 'keep_days'];

    public function index(Request $request)
    {
        $reads = $request->user()?->can(PermissionList::MANAGE_FORM_MESSAGES->value);

        $forms = Form::query()
            ->when($reads, fn ($query) => $query->withCount([
                'messages',
                'messages as new_messages_count' => fn ($messages) => $messages->where('status', FormMessageStatus::NEW->value),
            ]))
            ->orderBy('id')
            ->get();

        return $this->sendResponse($forms);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Form, ResponseStatusCode::CREATED);
    }

    public function update(Request $request, Form $form)
    {
        return $this->save($request, $form, ResponseStatusCode::OK);
    }

    public function destroy(Request $request, Form $form)
    {
        // Its messages go with it: only for those who can delete them
        abort_unless($request->user()?->can(PermissionList::MANAGE_FORM_MESSAGES->value) || ! $form->messages()->exists(), 403);

        $form->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Form deleted successfully');
    }

    private function save(Request $request, Form $form, ResponseStatusCode $status): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'title' => ['required', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            ...FormFields::definitionRules(),
            'settings' => ['nullable', 'array'],
            'settings.submit_label' => ['nullable', 'string', 'max:1000'],
            'settings.success_message' => ['nullable', 'string', 'max:5000'],
            'settings.recipients' => ['nullable', 'array', 'max:20'],
            'settings.recipients.*' => ['required', 'email', 'max:255'],
            'settings.reply_enabled' => ['nullable', 'boolean'],
            'settings.reply_subject' => ['nullable', 'string', 'max:1000'],
            'settings.reply_message' => ['nullable', 'string', 'max:20000', 'required_if_accepted:settings.reply_enabled'],
            'settings.keep_days' => ['nullable', 'integer', 'between:1,3650'],
        ]);

        $validator->after(function ($validator) use ($request, $form) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (trim(Form::textOf($request->input('title'))) === '') {
                $validator->errors()->add('title', __('validation.required', ['attribute' => 'title']));
            }

            if (($owner = Form::findByName((string) $request->input('name'))) && ! $owner->is($form)) {
                $validator->errors()->add('name', __('creopse::forms.name_taken'));
            }

            if (FormFields::lacksOptions($request->input('fields'))) {
                $validator->errors()->add('fields', __('creopse::forms.no_options'));
            }

            if (FormFields::allHidden($request->input('fields'))) {
                $validator->errors()->add('fields', __('creopse::forms.all_hidden'));
            }
        });

        if ($validator->fails()) {
            return $this->sendResponse($validator->errors(), ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Form refused', ResponseErrorCode::FORM_INVALID_DATA);
        }

        $form->fill([
            'title' => $request->input('title'),
            'fields' => FormFields::clean($request->input('fields')),
            'settings' => Arr::only($request->input('settings') ?? [], self::SETTINGS),
            'is_active' => $request->boolean('is_active', $form->is_active ?? true),
        ]);
        $form->rename($request->input('name') ?: $form->name ?? $this->freeName($form));
        $form->save();

        return $this->sendResponse($form->refresh(), $status, 'Form saved successfully');
    }

    private function freeName(Form $form): string
    {
        $base = Str::limit(Str::slug(Form::textOf($form->title)), 80, '') ?: 'form';
        $name = $base;

        for ($i = 2; Form::findByName($name); $i++) {
            $name = "{$base}-{$i}";
        }

        return $name;
    }
}
