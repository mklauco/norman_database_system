<?php

declare(strict_types=1);

namespace App\Support\Telescope;

use Illuminate\Database\Eloquent\Builder;
use Laravel\Telescope\Storage\EntryModel;
use Laravel\Telescope\Storage\EntryQueryOptions;

/**
 * Telescope entry model whose tag search matches any part of a tag
 * ("batch" finds "route:susdat.batch.convert") instead of the whole tag.
 */
class ContainsTagEntryModel extends EntryModel
{
    /**
     * Scope the query to entries with a tag containing any of the comma-separated search terms.
     *
     * @param  Builder<static>  $query
     * @return $this
     */
    protected function whereTag($query, EntryQueryOptions $options)
    {
        $query->when($options->tag, function (Builder $query, string $tag): Builder {
            $terms = collect(explode(',', $tag))
                ->map(fn (string $term): string => trim($term))
                ->filter(fn (string $term): bool => $term !== '');

            if ($terms->isEmpty()) {
                return $query;
            }

            return $query->whereIn('uuid', function ($query) use ($terms): void {
                $query->select('entry_uuid')
                    ->from('telescope_entries_tags')
                    ->where(function ($query) use ($terms): void {
                        foreach ($terms as $term) {
                            $query->orWhere('tag', 'ilike', '%'.addcslashes($term, '\\%_').'%');
                        }
                    });
            });
        });

        return $this;
    }
}
