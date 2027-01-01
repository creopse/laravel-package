<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Creopse\Creopse\Casts\Json;
use Creopse\Creopse\Enums\FormMessageStatus;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * What a visitor sent with a form.
 *
 * @property int $id
 * @property int $form_id
 * @property array<int, array{key: string, label: string, type: string, value: mixed}> $data
 * @property FormMessageStatus $status
 * @property string|null $search_text
 * @property string|null $note
 * @property string|null $locale
 * @property string|null $page
 * @property CarbonInterface|null $created_at
 * @property Form $form
 */
class FormMessage extends Model
{
    use Prunable;

    protected $guarded = [];

    protected $hidden = ['search_text'];

    protected $casts = [
        'data' => Json::class,
        'status' => FormMessageStatus::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (FormMessage $message) {
            $message->search_text = mb_strtolower(implode("\n", array_column($message->lines(), 'text')));
        });

        static::deleted(function (FormMessage $message) {
            foreach ($message->data as $entry) {
                if ($entry['type'] === 'file' && isset($entry['value']['path'])) {
                    rescue(fn () => self::disk()->delete($entry['value']['path']));
                }
            }
        });
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** Never the public disk: what visitors send is private */
    public static function disk(): Filesystem
    {
        return Storage::disk(config('creopse.forms.disk', 'local'));
    }

    /**
     * The first address that the visitor gave.
     */
    public function email(): ?string
    {
        $entry = collect($this->data)->first(fn (array $entry) => $entry['type'] === 'email' && filled($entry['value']));

        return $entry['value'] ?? null;
    }

    /**
     * The values as they are read, by label.
     *
     * @return array<int, array{label: string, text: string}>
     */
    public function lines(): array
    {
        return array_map(fn (array $entry) => [
            'label' => Form::textOf($entry['label']),
            'text' => self::textOfValue($entry),
        ], array_values($this->data));
    }

    /**
     * @param  array{key: string, label: string, type: string, value: mixed}  $entry
     */
    public static function textOfValue(array $entry): string
    {
        $value = $entry['value'];

        return match (true) {
            $entry['type'] === 'consent' => $value ? (string) __('creopse::forms.yes') : (string) __('creopse::forms.no'),
            $entry['type'] === 'file' => is_array($value) ? (string) $value['name'] : '',
            is_array($value) => implode(', ', array_map(Form::textOf(...), $value)),
            default => Form::textOf((string) $value),
        };
    }

    /**
     * Those of the forms that only keep their messages for a while.
     *
     * @return Builder<FormMessage>
     */
    public function prunable(): Builder
    {
        $limits = Form::all()->mapWithKeys(fn (Form $form) => [$form->id => (int) $form->setting('keep_days')])->filter(fn (int $days) => $days > 0);

        return self::query()->where(function (Builder $query) use ($limits) {
            $query->whereRaw('0 = 1');

            foreach ($limits as $form => $days) {
                $query->orWhere(fn (Builder $old) => $old->where('form_id', $form)->where('created_at', '<', now()->subDays($days)));
            }
        });
    }

    /**
     * @param  Builder<FormMessage>  $query
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $pattern = '%'.preg_replace('/[!%_]/', '!$0', mb_strtolower($text)).'%';

        $query->where(fn (Builder $q) => $q
            ->whereRaw("search_text LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("LOWER(note) LIKE ? ESCAPE '!'", [$pattern]));
    }
}
