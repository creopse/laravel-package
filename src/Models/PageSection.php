<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Casts\Json;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class PageSection extends Pivot
{
    protected $table = 'page_section';

    protected $guarded = [];

    protected $foreignKey = 'section_id';

    protected $relatedKey = 'page_id';

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'data' => Json::class,
        'settings' => Json::class,
    ];

    /**
     * Find in one query the sources of the data shown by these sections: a
     * section may show the data entered for another page.
     *
     * @param  Collection<int, Section>  $sections
     * @return Collection<int, Section>
     */
    public static function loadSourcesOf(Collection $sections): Collection
    {
        $key = fn (mixed ...$ids) => json_encode(array_map(fn ($id) => $id === null ? null : (string) $id, $ids));

        $pivots = $sections->map(fn (Section $section) => $section->getRelation('pivot'));
        $sourcePageIds = $pivots->pluck('data_source_page_id')->filter()->unique();

        $sources = $sourcePageIds->isEmpty() ? collect() : static::query()
            ->whereIn('page_id', $sourcePageIds)
            ->whereIn('section_id', $sections->modelKeys())
            ->get()
            ->keyBy(fn (self $pivot) => $key($pivot->section_id, $pivot->page_id, $pivot->link_id));

        return $sections->each(function (Section $section) use ($sources, $key) {
            $pivot = $section->getRelation('pivot');

            $pivot->setRelation('source', $sources->get(
                $key($section->id, $pivot->data_source_page_id, $pivot->data_source_link_id)
            ));
        });
    }

    /**
     * The pivot that holds the data to show, if it is another one.
     */
    public function source(): ?self
    {
        return $this->relationLoaded('source')
            ? $this->getRelation('source')
            : static::where('section_id', $this->section_id)
                ->where('page_id', $this->data_source_page_id)
                ->where('link_id', $this->data_source_link_id)
                ->first();
    }

    protected function setKeysForSaveQuery($query)
    {
        $query->where('section_id', $this->getAttribute('section_id'))
            ->where('page_id', $this->getAttribute('page_id'))
            ->where('link_id', $this->getAttribute('link_id'));

        return $query;
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function dataSourcePage(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'data_source_page_id');
    }
}
