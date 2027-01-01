<?php

namespace Creopse\Creopse\Http\Resources\Content;

use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Menu
 */
class MenuResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $menu = Functions::convertKeysToCamelCase(parent::toArray($request));

        // On the site, in the language of the page
        foreach ($menu['items'] ?? [] as $key => $item) {
            if (str_starts_with((string) ($item['path'] ?? ''), '/')) {
                $menu['items'][$key]['path'] = app(SiteLanguages::class)->localize($item['path']);
            }
        }

        return $menu;
    }
}
