<?php

namespace Creopse\Creopse\Http\Resources\Content;

use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Permalink
 */
class PermalinkResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $values = parent::toArray($request);

        // On the site, in the language of the page
        if (str_starts_with((string) ($values['path_prefix'] ?? ''), '/')) {
            $values['path_prefix'] = app(SiteLanguages::class)->localize($values['path_prefix']);
        }

        return Functions::convertKeysToCamelCase($values);
    }
}
