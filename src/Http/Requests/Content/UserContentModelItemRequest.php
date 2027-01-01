<?php

namespace Creopse\Creopse\Http\Requests\Content;

use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Traits\FindsVisitorLocale;
use Creopse\Creopse\Traits\RequestValidationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Support\Str;

/**
 * What a visitor sends with a form of the site, checked against the fields
 * that its content model declares.
 *
 * A message refused by mistake is lost: the fields that the model does not
 * declare are accepted, and so are the values missing from a list of options.
 */
class UserContentModelItemRequest extends FormRequest
{
    use FindsVisitorLocale, RequestValidationException;

    private const TEXT_TYPES = ['text', 'textarea', 'editor', 'i18n-text', 'i18n-textarea', 'i18n-editor', 'single-select'];

    /**
     * The errors are for the visitor, in their language. What follows, such as
     * the notification of the admins, keeps that of the site.
     */
    public function validateResolved(): void
    {
        $locale = app()->getLocale();
        app()->setLocale($this->user('sanctum')->preferences['locale'] ?? $this->visitorLocale($this));

        try {
            parent::validateResolved();
        } finally {
            app()->setLocale($locale);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'nullable|string|max:255',
            'content_model_data' => 'nullable|array',
            'content_model_data.index' => 'nullable|array',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $contentModel = $this->contentModel();

            // The controller refuses the other models
            if ($validator->errors()->isNotEmpty() || ! $contentModel?->isUserEditable()) {
                return;
            }

            $data = $this->input('content_model_data') ?? [];
            $maxSize = (int) config('creopse.forms.max_size_kb', 256);

            if ($maxSize > 0 && strlen((string) json_encode($data)) > $maxSize * 1024) {
                $validator->errors()->add('content_model_data', __('creopse::forms.too_large'));

                return;
            }

            if ($this->isMethod('post') && $this->isBlank([$this->input('title'), $data])) {
                $validator->errors()->add('content_model_data', __('creopse::forms.empty'));
            }

            if ($this->isMethod('post') || $this->has('content_model_data')) {
                $validator->errors()->merge($this->fieldErrors($contentModel, $data['index'] ?? []));
            }
        });
    }

    public function contentModel(): ?ContentModel
    {
        $item = $this->route('contentModelItem');

        if ($item instanceof ContentModelItem) {
            return $item->contentModel;
        }

        $name = $this->input('content_model_id');

        return is_scalar($name) ? ContentModel::where('name', $name)->first() : null;
    }

    /**
     * Only the robots fill the field that `SpamTrap` hides from the visitors.
     */
    public function isTrapped(): bool
    {
        return $this->filled('trap');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<string, array<int, string>>
     */
    private function fieldErrors(ContentModel $contentModel, array $values): array
    {
        $rules = [];
        $labels = [];

        foreach ($this->fieldsOf($contentModel) as $field) {
            $key = $this->normalize($field['key']);
            $label = $field['label'] ?? null;
            $label = is_string($label) ? (Functions::trans($label) ?: $label) : '';

            $rules[$key] = $this->rulesOf($field);
            $labels[$key] = Str::startsWith($label, '{') || $label === '' ? $field['key'] : $label;
        }

        $values = Arr::mapWithKeys($values, fn ($value, $key) => [$this->normalize((string) $key) => $value]);

        return ValidatorFacade::make($values, $rules, [], $labels)->errors()->toArray();
    }

    /**
     * The fields are under `index`, or at the root of the older structures.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fieldsOf(ContentModel $contentModel): array
    {
        $structure = $contentModel->data_structure;
        $fields = is_array($structure) ? ($structure['index'] ?? $structure) : [];

        return array_values(array_filter(
            is_array($fields) ? $fields : [],
            fn ($field) => is_array($field) && is_string($field['key'] ?? null) && is_string($field['type'] ?? null)
        ));
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<int, mixed>
     */
    private function rulesOf(array $field): array
    {
        $type = $field['type'];
        $isRequired = ($field['required'] ?? false) === true && config('creopse.forms.check_required', true);
        $rules = [$isRequired ? 'required' : 'nullable'];

        if ($isRequired && $type === 'checkbox') {
            $rules[] = 'accepted';
        }

        if ($type === 'number') {
            $rules[] = 'numeric';
        }

        if (in_array($type, self::TEXT_TYPES, true)) {
            $rules[] = function (string $attribute, mixed $value, callable $fail) {
                if (is_array($value)) {
                    $fail('validation.string')->translate();
                }
            };
        }

        // No type says that a text is an address, but its name does
        if ($type === 'text' && preg_match('/(^|_)e?_?mail$/', Str::snake($field['key']))) {
            $rules[] = 'email';
        }

        return $rules;
    }

    /**
     * The names reach the server in snake case. A dot would mean a nested
     * value to the validator.
     */
    private function normalize(string $key): string
    {
        return Str::camel(str_replace('.', '_', $key));
    }

    private function isBlank(mixed $value): bool
    {
        return is_array($value)
            ? collect($value)->every(fn ($entry) => $this->isBlank($entry))
            : $value === null || $value === false || (is_string($value) && trim($value) === '');
    }
}
