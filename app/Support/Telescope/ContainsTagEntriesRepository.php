<?php

declare(strict_types=1);

namespace App\Support\Telescope;

use Illuminate\Support\Collection;
use Laravel\Telescope\EntryResult;
use Laravel\Telescope\Storage\DatabaseEntriesRepository;
use Laravel\Telescope\Storage\EntryQueryOptions;

/**
 * Telescope database repository that lists entries through ContainsTagEntryModel,
 * so the "Search Tag" box matches any part of a tag.
 */
class ContainsTagEntriesRepository extends DatabaseEntriesRepository
{
    /**
     * Return all the entries of a given type.
     *
     * @param  string|null  $type
     * @return Collection<int, EntryResult>
     */
    public function get($type, EntryQueryOptions $options)
    {
        return ContainsTagEntryModel::on($this->connection)
            ->withTelescopeOptions($type, $options)
            ->take($options->limit)
            ->orderByDesc('sequence')
            ->get()
            ->reject(fn (ContainsTagEntryModel $entry): bool => ! is_array($entry->content))
            ->map(fn (ContainsTagEntryModel $entry): EntryResult => new EntryResult(
                $entry->uuid,
                $entry->sequence,
                $entry->batch_id,
                $entry->type,
                $entry->family_hash,
                $entry->content,
                $entry->created_at,
                []
            ))
            ->values();
    }
}
