<?php

namespace Creopse\Creopse\Services;

use Closure;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Models\FormMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as Validation;

/**
 * What the fields of a form accept, and what is kept of them.
 */
class FormFields
{
    public const TYPES = ['text', 'email', 'phone', 'textarea', 'number', 'date', 'select', 'radio', 'checkboxes', 'consent', 'file'];

    private const WITH_OPTIONS = ['select', 'radio', 'checkboxes'];

    public const DEFAULT_FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods'];

    /**
     * The rules of a form made in the panel.
     *
     * @return array<string, mixed>
     */
    public static function definitionRules(): array
    {
        return [
            'fields' => ['required', 'array', 'min:1', 'max:50'],
            // The names travel in camel case and in snake case: none can be lost on the way
            'fields.*.key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9]*$/', 'distinct'],
            'fields.*.type' => ['required', Rule::in(self::TYPES)],
            'fields.*.label' => ['required', 'string', 'max:5000', self::written()],
            'fields.*.placeholder' => ['nullable', 'string', 'max:1000'],
            'fields.*.help' => ['nullable', 'string', 'max:2000'],
            'fields.*.required' => ['nullable', 'boolean'],
            // Kept in the form, but no longer asked
            'fields.*.hidden' => ['nullable', 'boolean'],
            'fields.*.width' => ['nullable', Rule::in(['full', 'half'])],
            'fields.*.options' => ['nullable', 'array', 'max:200'],
            'fields.*.options.*' => ['required', 'string', 'max:1000', self::written()],
        ];
    }

    /**
     * @param  array<int, mixed>  $fields
     * @return array<int, array<string, mixed>>
     */
    public static function clean(array $fields): array
    {
        return array_map(fn (array $field) => [
            'key' => $field['key'],
            'type' => $field['type'],
            'label' => $field['label'],
            'placeholder' => $field['placeholder'] ?? '',
            'help' => $field['help'] ?? '',
            'required' => (bool) ($field['required'] ?? false),
            'hidden' => (bool) ($field['hidden'] ?? false),
            'width' => $field['width'] ?? 'full',
            'options' => in_array($field['type'], self::WITH_OPTIONS, true) ? array_values($field['options'] ?? []) : [],
        ], array_values($fields));
    }

    /**
     * Whether a choice has nothing to choose from.
     *
     * @param  array<int, mixed>  $fields
     */
    public static function lacksOptions(array $fields): bool
    {
        return collect($fields)->contains(fn ($field) => in_array($field['type'] ?? null, self::WITH_OPTIONS, true) && empty($field['options']));
    }

    /**
     * Whether visitors would be asked nothing.
     *
     * @param  array<int, mixed>  $fields
     */
    public static function allHidden(array $fields): bool
    {
        return collect($fields)->every(fn ($field) => (bool) ($field['hidden'] ?? false));
    }

    /**
     * Checks what a visitor sent. The choices are sent by their place in the
     * list: the texts change with the language.
     *
     * @param  array<string, mixed>  $values
     */
    public static function check(Form $form, array $values): Validation
    {
        $rules = [];
        $labels = [];
        $texts = [];

        foreach ($form->shownFields() as $field) {
            $rules[$field['key']] = self::rulesOf($field);
            $labels[$field['key']] = Str::limit(strip_tags(Form::textOf($field['label'])), 80);
            $last = count($field['options'] ?? []) - 1;

            if ($field['type'] === 'consent') {
                // Its label is a whole sentence
                $texts[$field['key'].'.required'] = $texts[$field['key'].'.accepted'] = __('creopse::forms.consent_needed');
            }

            if ($field['type'] === 'checkboxes') {
                $rules[$field['key'].'.*'] = ['integer', "between:0,{$last}", 'distinct'];
                $labels[$field['key'].'.*'] = $labels[$field['key']];
            }
        }

        return Validator::make($values, $rules, $texts, $labels);
    }

    /**
     * What is kept of a message that was accepted, its files included.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, array{key: string, label: string, type: string, value: mixed}>
     */
    public static function keep(Form $form, array $values): array
    {
        return array_map(fn (array $field) => [
            'key' => $field['key'],
            'label' => $field['label'],
            'type' => $field['type'],
            'value' => self::valueOf($form, $field, $values[$field['key']] ?? null),
        ], $form->shownFields());
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function valueOf(Form $form, array $field, mixed $value): mixed
    {
        $options = $field['options'] ?? [];

        if ($field['type'] === 'consent') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        if ($value === null || $value === '') {
            return null;
        }

        return match ($field['type']) {
            'select', 'radio' => $options[(int) $value] ?? null,
            'checkboxes' => array_values(array_map(fn ($place) => $options[(int) $place], (array) $value)),
            'file' => self::store($form, $value),
            // A form with a file sends its line breaks in another way
            default => str_replace(["\r\n", "\r"], "\n", trim((string) $value)),
        };
    }

    /**
     * @return array{name: string, size: int, path: string}
     */
    private static function store(Form $form, UploadedFile $file): array
    {
        $path = FormMessage::disk()->putFileAs(
            "creopse-forms/{$form->id}",
            $file,
            Str::random(40).'.'.strtolower($file->getClientOriginalExtension()),
        );

        abort_if($path === false, 500, 'The file could not be stored');

        return ['name' => mb_substr($file->getClientOriginalName(), 0, 200), 'size' => (int) $file->getSize(), 'path' => $path];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<int, mixed>
     */
    private static function rulesOf(array $field): array
    {
        $isRequired = (bool) ($field['required'] ?? false);
        $last = count($field['options'] ?? []) - 1;

        $rules = match ($field['type']) {
            'email' => ['string', 'email', 'max:255'],
            'phone' => ['string', 'max:40', 'regex:/^[0-9+().\/\s-]{4,}$/'],
            'number' => ['numeric'],
            'date' => ['date_format:Y-m-d'],
            'select', 'radio' => ['integer', "between:0,{$last}"],
            'checkboxes' => ['array', 'max:'.($last + 1)],
            'consent' => $isRequired ? ['accepted'] : ['boolean'],
            'file' => self::fileRules(),
            'textarea' => ['string', 'max:20000'],
            default => ['string', 'max:1000'],
        };

        return [$isRequired ? 'required' : 'nullable', ...$rules];
    }

    /**
     * The name and the content must both be of an accepted type.
     *
     * @return array<int, mixed>
     */
    private static function fileRules(): array
    {
        $types = implode(',', config('creopse.forms.file_types') ?: self::DEFAULT_FILE_TYPES);

        return ['file', "extensions:{$types}", "mimes:{$types}", 'max:'.(int) config('creopse.forms.max_file_size_kb', 10240)];
    }

    /**
     * A text that has at least one language.
     */
    private static function written(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (trim(Form::textOf($value)) === '') {
                $fail('validation.required')->translate();
            }
        };
    }
}
