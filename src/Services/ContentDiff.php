<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Tells in words what changed between two versions of a content.
 *
 * The labels and the names come as they are stored, in every language: the
 * admin panel shows them in the language of the user.
 */
class ContentDiff
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<int, array{field: string|null, labels: array<int, string>, lang: string|null, before: mixed, after: mixed, sameText: bool}>
     */
    public function between(Model $subject, array $before, array $after): array
    {
        // Naming the tags or the sections takes queries: only for what changed
        foreach (array_intersect_key($before, $after) as $name => $value) {
            if ($value === $after[$name]) {
                unset($before[$name], $after[$name]);
            }
        }

        $old = $this->describe($subject, $before);
        $new = $this->describe($subject, $after);
        $changes = [];

        foreach (array_keys($new + $old) as $path) {
            $from = $old[$path]['value'] ?? null;
            $to = $new[$path]['value'] ?? null;

            // An empty field may be missing, null or an empty text
            if ($from === $to || (blank($from) && blank($to) && ! is_bool($from) && ! is_bool($to))) {
                continue;
            }

            $entry = $new[$path] ?? $old[$path];

            // Sections never moved by hand have no order of their own
            if ($path === 'sections_order' && (blank($from) || blank($to))) {
                continue;
            }

            $changes[] = [
                'field' => $entry['field'],
                'labels' => $entry['labels'],
                'lang' => $entry['lang'],
                'before' => $this->text($from),
                'after' => $this->text($to),
                // Only the layout changed: both texts look the same
                'sameText' => $this->text($from) === $this->text($to),
            ];
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, array{field: string|null, labels: array<int, string>, lang: string|null, value: mixed}>
     */
    private function describe(Model $subject, array $state): array
    {
        $entries = [];

        foreach ($state as $name => $value) {
            match ($name) {
                'content_model_data' => $this->addData($entries, $name, $value, $subject instanceof ContentModelItem ? $subject->contentModel?->data_structure : null),
                'data' => $this->addData($entries, $name, $value, $this->sectionOf($subject)?->data_structure),
                'settings' => $this->addData($entries, $name, $value, $this->sectionOf($subject)?->settings_structure),
                'tags' => $this->addValue($entries, $name, $name, [], NewsTag::whereKey($value ?? [])->pluck('name')->sort()->values()->all()),
                'categories' => $this->addValue($entries, $name, $name, [], NewsCategory::whereKey($value ?? [])->pluck('name')->sort()->values()->all()),
                'related_items' => $this->addValue($entries, $name, $name, [], ContentModelItem::whereKey($value ?? [])->pluck('title')->filter()->sort()->values()->all()),
                'seo' => $this->addSeo($entries, is_array($value) ? $value : []),
                'sections' => $this->addValue($entries, $name, $name, [], $this->sectionNames(
                    array_map(fn (array $section) => $section['section_id'], $value ?? []), 'id'
                )),
                'sections_order', 'sections_disabled' => $this->addValue($entries, $name, $name, [], $this->sectionNames(
                    array_map(fn ($entry) => Str::before((string) $entry, '__'), array_values((array) $value)), 'slug'
                )),
                default => $this->addValue($entries, $name, $name, [], $value),
            };
        }

        return $entries;
    }

    /**
     * Data entered in a form: its groups of fields come from the structure.
     *
     * @param  array<string, array{field: string|null, labels: array<int, string>, lang: string|null, value: mixed}>  $entries
     */
    private function addData(array &$entries, string $name, mixed $data, mixed $structure): void
    {
        $structure = is_array($structure) ? $structure : [];

        foreach (is_array($data) ? $data : [] as $group => $content) {
            $definition = $this->entryOf($structure, (string) $group);
            $labels = $group === 'index' ? [] : [(string) ($definition['title'] ?? $group)];
            $fields = $definition['items'] ?? ($group === 'index' ? $definition : []);

            foreach (is_array($content) ? $content : [] as $key => $value) {
                // Either a field, or a row of a list
                if (is_int($key) && is_array($value)) {
                    foreach ($value as $field => $fieldValue) {
                        $this->addValue($entries, "{$name}.{$group}.{$key}.{$field}", null, [
                            ...$labels, '#'.($key + 1), $this->labelOf($fields, (string) $field),
                        ], $fieldValue);
                    }
                } else {
                    $this->addValue($entries, "{$name}.{$group}.{$key}", null, [...$labels, $this->labelOf($fields, (string) $key)], $value);
                }
            }
        }
    }

    /**
     * @param  array<string, array{field: string|null, labels: array<int, string>, lang: string|null, value: mixed}>  $entries
     * @param  array<string, string|bool|null>  $seo
     */
    private function addSeo(array &$entries, array $seo): void
    {
        foreach (['title', 'description', 'image'] as $key) {
            $this->addValue($entries, "seo.{$key}", "seo_{$key}", [], $seo[$key] ?? null);
        }

        $this->addValue($entries, 'seo.noindex', 'seo_noindex', [], (bool) ($seo['noindex'] ?? false));
    }

    /**
     * @param  array<string, array{field: string|null, labels: array<int, string>, lang: string|null, value: mixed}>  $entries
     * @param  array<int, string>  $labels
     */
    private function addValue(array &$entries, string $path, ?string $field, array $labels, mixed $value): void
    {
        $translations = $this->translations($value);

        foreach ($translations ?? ['' => $value] as $lang => $text) {
            if (is_array($text) && (! array_is_list($text) || array_filter($text, is_array(...)))) {
                $text = json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            $entries[rtrim("{$path}@{$lang}", '@')] = [
                'field' => $field === null ? null : Str::camel($field),
                'labels' => $labels,
                'lang' => $lang ?: null,
                'value' => $text,
            ];
        }
    }

    /**
     * The texts entered in several languages are stored as {"en": …, "fr": …}.
     *
     * @return array<string, mixed>|null
     */
    private function translations(mixed $value): ?array
    {
        $texts = is_string($value) && str_starts_with(ltrim($value), '{') ? json_decode($value, true) : null;

        if (! is_array($texts) || ! $texts) {
            return null;
        }

        foreach ($texts as $lang => $text) {
            if (! preg_match('/^[a-z]{2,3}([-_][a-z]+)?$/i', (string) $lang) || is_array($text)) {
                return null;
            }
        }

        return $texts;
    }

    private function text(mixed $value): mixed
    {
        if (! is_string($value) || ! str_contains($value, '<')) {
            return $value;
        }

        $text = preg_replace('~<(?:br|/p|/h\d|/li|/tr|/div|/blockquote)\b[^>]*>~i', "\n", $value);

        return trim((string) preg_replace("/\n\s*\n+/", "\n", html_entity_decode(strip_tags((string) $text), ENT_QUOTES)));
    }

    /**
     * @param  array<int|string, mixed>  $fields
     */
    private function labelOf(array $fields, string $key): string
    {
        foreach ($fields as $field) {
            if (is_array($field) && Str::camel((string) ($field['key'] ?? $field['name'] ?? '')) === Str::camel($key)) {
                return (string) ($field['label'] ?? $field['title'] ?? $key);
            }
        }

        return $key;
    }

    /**
     * @param  array<int|string, mixed>  $structure
     * @return array<int|string, mixed>
     */
    private function entryOf(array $structure, string $group): array
    {
        foreach ($structure as $key => $entry) {
            if (Str::camel((string) $key) === Str::camel($group) && is_array($entry)) {
                return $entry;
            }
        }

        return [];
    }

    private function sectionOf(Model $subject): ?Section
    {
        return $subject instanceof PageSection ? Section::find($subject->getAttribute('section_id')) : null;
    }

    /**
     * @param  array<int, int|string>  $values
     * @return array<int, string>
     */
    private function sectionNames(array $values, string $column): array
    {
        $names = Section::whereIn($column, $values)->get()->mapWithKeys(
            fn (Section $section) => [$section->getAttribute($column) => (string) ($section->getAttribute('title') ?: $section->getAttribute('name'))]
        );

        return array_values(array_map(fn ($value) => $names[$value] ?? (string) $value, $values));
    }
}
