<?php

declare(strict_types=1);

namespace Database\Seeders\EmpodatLegacy\Reconcile;

use RuntimeException;

/**
 * Restores the position of station 82177 (Pero, IT) in empodat_stations, whose
 * decimals were lost at import because the source file used a decimal comma.
 * Only `latitude` and `longitude` are written, and only where both still equal
 * the approved old values; a station already at both new values counts as done.
 * A listed station that is missing or holds any other value stops the run
 * before anything is written.
 *
 * Production (dry run = the same without the -e flags):
 *   docker exec -e RECONCILE_MODE=execute -e RECONCILE_EXECUTE=true -e RECONCILE_EXPECT_PG_DATABASE=nds nds-app php artisan db:seed --class='Database\Seeders\EmpodatLegacy\Reconcile\ReconcileStationPositionsSeeder' --force
 */
final class ReconcileStationPositionsSeeder extends ReconcileSeeder
{
    private const TABLE = 'empodat_stations';

    private const TOLERANCE = 1e-9;

    /**
     * Station id => approved old (wrong) and new position.
     *
     * @var array<int, array{old: array{latitude: float, longitude: float}, new: array{latitude: float, longitude: float}}>
     */
    private const STATIONS = [
        82177 => [
            'old' => ['latitude' => 45.0, 'longitude' => 9.0],
            'new' => ['latitude' => 45.510701, 'longitude' => 9.073292],
        ],
    ];

    /** @var list<int> */
    private array $toChange = [];

    protected function plan(): int
    {
        $this->toChange = [];
        $done = 0;
        $problems = [];

        $current = $this->pg->table(self::TABLE)
            ->whereIn('id', array_keys(self::STATIONS))
            ->get(['id', 'latitude', 'longitude'])
            ->keyBy('id');

        foreach (self::STATIONS as $id => $approved) {
            $state = $this->state($current->get($id), $approved);
            if ($state === 'change') {
                $this->toChange[] = $id;
            } elseif ($state === 'done') {
                $done++;
            } else {
                $problems[] = $id;
            }
        }

        $this->say('Listed stations: '.count(self::STATIONS));
        $this->say('Positions to restore: '.count($this->toChange));
        foreach ($this->toChange as $id) {
            $old = self::STATIONS[$id]['old'];
            $new = self::STATIONS[$id]['new'];
            $this->say('Station '.$id.': latitude '.$old['latitude'].', longitude '.$old['longitude']
                .' -> latitude '.$new['latitude'].', longitude '.$new['longitude']);
        }
        $this->say('Already done: '.$done);
        $this->say('Missing or other value: '.count($problems));
        if ($problems !== []) {
            $this->say('Problem ids: '.implode(', ', $problems));
        }

        return count($this->toChange);
    }

    protected function apply(ReconcileAudit $audit): void
    {
        $started = microtime(true);

        $this->pg->transaction(function () use ($audit, $started): void {
            $current = $this->pg->table(self::TABLE)
                ->whereIn('id', array_keys(self::STATIONS))
                ->lockForUpdate()
                ->get(['id', 'latitude', 'longitude'])
                ->keyBy('id');

            $ids = [];
            $before = [];
            $problems = [];
            foreach (self::STATIONS as $id => $approved) {
                $row = $current->get($id);
                $state = $this->state($row, $approved);
                if ($state === 'change') {
                    $ids[] = $id;
                    $before[] = ['id' => $id, 'latitude' => (float) $row->latitude, 'longitude' => (float) $row->longitude];
                } elseif ($state === 'other') {
                    $problems[] = $id;
                }
            }

            if ($problems !== []) {
                throw new RuntimeException('Stations missing or with another position than approved, nothing written: '.implode(', ', $problems));
            }

            foreach ($ids as $id) {
                $this->pg->table(self::TABLE)->where('id', $id)->update(self::STATIONS[$id]['new']);
            }

            $audit->logFill(
                'Station positions lost decimals',
                self::TABLE,
                ['latitude', 'longitude'],
                $ids,
                $before,
                (int) ((microtime(true) - $started) * 1000),
            );
            $this->say('Rows changed: '.count($ids).' of '.count($this->toChange).' planned.');
        });
    }

    protected function notes(): string
    {
        return 'Restore the lost decimals of station positions in empodat_stations';
    }

    /**
     * @param  array{old: array{latitude: float, longitude: float}, new: array{latitude: float, longitude: float}}  $approved
     * @return 'change'|'done'|'other'
     */
    private function state(?object $row, array $approved): string
    {
        if ($row === null) {
            return 'other';
        }

        if ($this->matches($row, $approved['old'])) {
            return 'change';
        }

        return $this->matches($row, $approved['new']) ? 'done' : 'other';
    }

    /** @param  array{latitude: float, longitude: float}  $position */
    private function matches(object $row, array $position): bool
    {
        if ($row->latitude === null || $row->longitude === null) {
            return false;
        }

        return abs((float) $row->latitude - $position['latitude']) <= self::TOLERANCE
            && abs((float) $row->longitude - $position['longitude']) <= self::TOLERANCE;
    }
}
