<?php

namespace Creopse\Creopse\Helpers;

/**
 * Checks that a data or settings structure follows the format the admin
 * reads. Anything else is saved without a word, then displayed as an empty
 * form.
 *
 * A data structure has an optional "index" list (the single fields), every
 * other key being a group of fields. A settings structure only has groups.
 */
class StructureValidator
{
    /**
     * @param  array<array-key, mixed>  $structure
     * @return array<int, string>
     */
    public static function errors(array $structure, bool $hasIndex = true): array
    {
        $errors = [];

        if ($structure !== [] && array_is_list($structure)) {
            return ['The structure must be an object, not a list.'];
        }

        foreach ($structure as $key => $value) {
            if ($hasIndex && $key === 'index') {
                array_push($errors, ...self::fieldErrors($value, 'index'));

                continue;
            }

            if (! is_array($value) || ! array_key_exists('items', $value)) {
                $errors[] = "{$key}: expected an object with \"key\", \"title\" and \"items\".";

                continue;
            }

            if (! self::isFilled($value['title'] ?? null)) {
                $errors[] = "{$key}: \"title\" is missing.";
            }

            array_push($errors, ...self::fieldErrors($value['items'], "{$key}.items"));
        }

        return $errors;
    }

    /**
     * @return array<int, string>
     */
    private static function fieldErrors(mixed $fields, string $path): array
    {
        if (! is_array($fields) || ! array_is_list($fields)) {
            return ["{$path}: expected a list of fields."];
        }

        $errors = [];
        $keys = [];

        foreach ($fields as $i => $field) {
            if (! is_array($field)) {
                $errors[] = "{$path}[{$i}]: expected an object.";

                continue;
            }

            foreach (['key' => 'name', 'type' => null, 'label' => 'title'] as $attribute => $mistake) {
                if (self::isFilled($field[$attribute] ?? null)) {
                    continue;
                }

                $errors[] = "{$path}[{$i}]: \"{$attribute}\" is missing."
                    .($mistake !== null && isset($field[$mistake]) ? " Use \"{$attribute}\" instead of \"{$mistake}\"." : '');
            }

            $key = $field['key'] ?? null;

            if (is_string($key) && $key !== '') {
                if (in_array($key, $keys, true)) {
                    $errors[] = "{$path}[{$i}]: the key \"{$key}\" is used more than once.";
                }

                $keys[] = $key;
            }
        }

        return $errors;
    }

    private static function isFilled(mixed $value): bool
    {
        return (is_string($value) && trim($value) !== '') || (is_array($value) && $value !== []);
    }
}
