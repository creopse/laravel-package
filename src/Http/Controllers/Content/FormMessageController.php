<?php

namespace Creopse\Creopse\Http\Controllers\Content;

use Creopse\Creopse\Enums\FormMessageStatus;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Models\FormMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The messages received with the forms, for those who answer them.
 */
class FormMessageController extends Controller
{
    private const MAX_PER_PAGE = 100;

    public function index(Request $request)
    {
        $messages = $this->search($request)->paginate(min($this->pageSize($request) ?? 20, self::MAX_PER_PAGE));

        return $this->sendResponse([
            'items' => array_map($this->present(...), $messages->items()),
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    public function show(FormMessage $formMessage)
    {
        return $this->sendResponse($this->present($formMessage));
    }

    public function update(Request $request, FormMessage $formMessage)
    {
        $validator = Validator::make($request->all(), [
            'status' => ['sometimes', Rule::enum(FormMessageStatus::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return $this->sendResponse($validator->errors(), ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Message refused', ResponseErrorCode::FORM_INVALID_DATA);
        }

        $formMessage->update($validator->validated());

        return $this->sendResponse($this->present($formMessage), ResponseStatusCode::OK, 'Message updated successfully');
    }

    /**
     * Changes or deletes several messages at once.
     */
    public function updateMany(Request $request)
    {
        $validator = Validator::make($request->all(), [
            ...$this->idsRules(),
            'status' => ['required', Rule::enum(FormMessageStatus::class)],
        ]);

        if ($validator->fails()) {
            return $this->sendResponse($validator->errors(), ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Messages refused', ResponseErrorCode::FORM_INVALID_DATA);
        }

        FormMessage::whereKey($request->input('ids'))->update(['status' => $request->input('status')]);

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Messages updated successfully');
    }

    public function destroyMany(Request $request)
    {
        $validator = Validator::make($request->all(), $this->idsRules());

        if ($validator->fails()) {
            return $this->sendResponse($validator->errors(), ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Messages refused', ResponseErrorCode::FORM_INVALID_DATA);
        }

        // One by one: each one deletes its files
        FormMessage::whereKey($request->input('ids'))->get()->each->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Messages deleted successfully');
    }

    /**
     * A file that the visitor joined. Always saved, never opened by the browser
     * at the address of the panel.
     */
    public function download(FormMessage $formMessage, string $key): StreamedResponse
    {
        $entry = collect($formMessage->data)->first(fn (array $entry) => $entry['key'] === $key && $entry['type'] === 'file');
        $path = $entry['value']['path'] ?? null;

        abort_unless($path && FormMessage::disk()->exists($path), 404);

        return response()->streamDownload(
            fn () => fpassthru(FormMessage::disk()->readStream($path)),
            str_replace(['/', '\\', '%'], '-', $entry['value']['name']),
            ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    /**
     * The messages of a form as a table for a spreadsheet.
     */
    public function export(Request $request, Form $form): StreamedResponse
    {
        $language = $request->query('language');
        $language = in_array($language, ['fr', 'en'], true) ? $language : app()->getLocale();
        app()->setLocale($language);

        // The fields asked today, then those of older messages
        $columns = collect($form->shownFields())->mapWithKeys(fn (array $field) => [$field['key'] => Form::textOf($field['label'])]);

        foreach ($this->search($request, $form)->lazyById(200, 'id') as $message) {
            foreach ($message->data as $entry) {
                $columns[$entry['key']] ??= Form::textOf($entry['label']);
            }
        }

        return response()->streamDownload(function () use ($request, $form, $columns, $language) {
            $output = fopen('php://output', 'w');
            // Excel reads the accents with this mark only, and expects the
            // separator of the language
            fwrite($output, "\u{FEFF}");
            $write = fn (array $cells) => fputcsv($output, array_map(self::cell(...), $cells), $language === 'fr' ? ';' : ',', '"', '');

            $write([__('creopse::forms.received_on'), __('creopse::forms.status'), ...$columns->values(), __('creopse::forms.note')]);

            foreach ($this->search($request, $form)->lazyById(200, 'id') as $message) {
                $values = collect($message->data)->keyBy('key');

                $write([
                    $message->created_at?->format('Y-m-d H:i'),
                    __("creopse::forms.statuses.{$message->status->value}"),
                    ...$columns->keys()->map(fn ($key) => $values->has($key) ? FormMessage::textOfValue($values[$key]) : ''),
                    $message->note,
                ]);
            }

            fclose($output);
        }, "{$form->name}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A text that a spreadsheet would run as a formula is kept as a text. A
     * number or a phone number is not one.
     */
    private static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^[+-][0-9][0-9 ().,]*$/D', $value) ? "'{$value}" : $value;
    }

    /**
     * @return Builder<FormMessage>
     */
    private function search(Request $request, ?Form $form = null): Builder
    {
        $formId = $form->id ?? $this->queryParameter($request, 'formId');
        $status = $this->queryParameter($request, 'status');
        $text = $this->queryParameter($request, 'query');

        $query = FormMessage::query()
            ->when(is_numeric($formId), fn (Builder $q) => $q->where('form_id', $formId))
            // The spam is only shown when it is asked for
            ->when(
                is_string($status) && FormMessageStatus::tryFrom($status) !== null,
                fn (Builder $q) => $q->where('status', $status),
                fn (Builder $q) => $q->where('status', '!=', FormMessageStatus::SPAM->value),
            )
            ->when(is_string($text) && trim($text) !== '', fn (Builder $q) => $q->search(trim((string) $text)));

        foreach (['from' => '>=', 'to' => '<='] as $name => $operator) {
            $day = $this->queryParameter($request, $name);

            if (is_string($day) && Carbon::hasFormat($day, 'Y-m-d')) {
                $date = Carbon::createFromFormat('Y-m-d', $day);
                $query->where('created_at', $operator, $name === 'from' ? $date->startOfDay() : $date->endOfDay());
            }
        }

        return $form ? $query : $query->latest('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(FormMessage $message): array
    {
        return [
            ...$message->toArray(),
            // Where a file is kept concerns the server only
            'data' => array_map(function (array $entry) {
                if ($entry['type'] === 'file' && is_array($entry['value'])) {
                    unset($entry['value']['path']);
                }

                return $entry;
            }, array_values($message->data)),
            'email' => $message->email(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function idsRules(): array
    {
        return ['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']];
    }
}
