<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * What the e-mail addresses and the phone numbers of the newsletter share.
 */
trait ManagesSubscribers
{
    /**
     * The form of the site is open to everyone, and the admin panel uses the
     * same address.
     */
    private function managesContent(Request $request): bool
    {
        return (bool) $request->user('sanctum')?->can(PermissionList::MANAGE_CONTENT->value);
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function invalid(Request $request, array $rules): ?JsonResponse
    {
        $validator = Validator::make($request->all(), $rules);

        return $validator->fails()
            ? $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            )
            : null;
    }

    /**
     * Add a list at once. What is already there is left as it is, those who
     * have unsubscribed included.
     *
     * @param  class-string<Model>  $model
     * @param  array<int, mixed>  $values
     */
    private function importInto(string $model, string $column, string $rule, array $values): JsonResponse
    {
        $values = collect($values)
            ->map(fn ($value) => is_scalar($value) ? trim((string) $value) : '')
            ->map(fn ($value) => $column === 'phone' ? preg_replace('/\s+/', '', $value) : $value)
            ->filter();

        $valid = $values->filter(fn ($value) => Validator::make([$column => $value], [$column => [$rule, 'max:255']])->passes())
            ->unique(fn ($value) => mb_strtolower($value));

        $added = 0;

        foreach ($valid->chunk(500) as $chunk) {
            $added += $model::insertOrIgnore($chunk->map(fn ($value) => [
                $column => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all());
        }

        return $this->sendResponse(['added' => $added, 'ignored' => $values->count() - $added]);
    }
}
