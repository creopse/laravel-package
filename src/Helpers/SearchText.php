<?php

namespace Creopse\Creopse\Helpers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Compares a search with the texts of the site.
 *
 * Titles and descriptions hold one text per language, as JSON. A LIKE on them
 * finds the codes of the languages, and misses an accent.
 */
class SearchText
{
    /**
     * Whether the texts hold all the words of the search, without looking at
     * capitals or accents.
     *
     * @param  array<int, string|null>  $texts  Plain texts, or one per language
     */
    public static function matches(array $texts, string $query): bool
    {
        $all = implode("\n", array_map(
            self::normalize(...),
            array_merge(...array_map(self::languages(...), array_values($texts)))
        ));

        foreach (self::words($query) as $word) {
            if (! str_contains($all, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public static function words(string $query): array
    {
        return array_values(array_unique(array_filter(
            explode(' ', self::normalize($query)),
            fn (string $word) => $word !== ''
        )));
    }

    /**
     * The text of each language, or the text itself.
     *
     * @return list<string>
     */
    public static function languages(?string $value): array
    {
        $languages = is_string($value) && str_starts_with($value, '{') ? json_decode($value, true) : null;

        return array_values(array_filter(is_array($languages) ? $languages : [$value], fn ($text) => is_string($text) && $text !== ''));
    }

    public static function normalize(string $text): string
    {
        $text = Str::squish(Str::lower(strip_tags($text)));

        // Only the Latin letters have an equivalent without accents
        return preg_match('/[^\p{Latin}\p{Common}\p{Inherited}]/u', $text) ? $text : Str::ascii($text);
    }

    /**
     * Keep the rows whose plain text columns hold all the words between them:
     * "Awa Diallo" is a first name and a last name.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  list<string>  $columns
     * @return Builder<T>
     */
    public static function whereContains(Builder $query, array $columns, string $search): Builder
    {
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            // "_" stands for any character: some databases tell "É" from "é"
            $pattern = '%'.preg_replace('/[^\x20-\x7E]|[%\\\\]/u', '_', $word).'%';

            $query->where(function (Builder $query) use ($columns, $pattern) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', $pattern);
                }
            });
        }

        return $query;
    }
}
