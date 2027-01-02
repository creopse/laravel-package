<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Casts\Json;
use Creopse\Creopse\Helpers\Functions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

/**
 * A form of the site, made in the panel.
 *
 * @property int $id
 * @property string $name what the pages of the site call it
 * @property array<int, string>|null $former_names
 * @property string $title
 * @property array<int, array<string, mixed>> $fields
 * @property array<string, mixed> $settings
 * @property bool $is_active
 */
class Form extends Model
{
    /** What the visitors need: the recipients, among others, are not for them */
    private const PUBLIC_SETTINGS = ['submit_label', 'success_message'];

    protected $guarded = [];

    protected $casts = [
        'former_names' => 'array',
        'fields' => Json::class,
        'settings' => Json::class,
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // The database would delete the messages, but not their files
        static::deleting(fn (Form $form) => $form->messages()->lazyById()->each->delete());
    }

    /**
     * @return HasMany<FormMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(FormMessage::class);
    }

    /**
     * The fields that visitors fill in, without the hidden ones.
     *
     * @return array<int, array<string, mixed>>
     */
    public function shownFields(): array
    {
        return array_values(array_filter($this->fields, fn (array $field) => ! ($field['hidden'] ?? false)));
    }

    /**
     * A page, a draft or the code of the site can still use a former name.
     */
    public static function findByName(string $name): ?self
    {
        return self::where('name', $name)->first()
            ?? self::whereNotNull('former_names')->get()->first(fn (Form $form) => in_array($name, $form->former_names ?? [], true));
    }

    /**
     * Gives another name to the form, without losing the pages that use it.
     */
    public function rename(string $name): void
    {
        if ($name === $this->name) {
            return;
        }

        $former = array_diff([...($this->former_names ?? []), $this->name], [$name, null]);
        $this->former_names = array_values(array_unique($former));
        $this->name = $name;
    }

    public function setting(string $key): mixed
    {
        return $this->settings[$key] ?? null;
    }

    /**
     * A text written in each language, or the same for all.
     */
    public static function textOf(mixed $text): string
    {
        if (! is_string($text)) {
            return '';
        }

        return is_array(json_decode($text, true)) ? Functions::trans($text) : $text;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSite(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'fields' => array_map(fn (array $field) => Arr::except($field, 'hidden'), $this->shownFields()),
            'settings' => array_intersect_key($this->settings, array_flip(self::PUBLIC_SETTINGS)),
        ];
    }
}
