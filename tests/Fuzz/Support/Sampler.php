<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Random\Randomizer;

/**
 * Picks inputs from the data: anchors that keep a search small, real records to take typical filter values
 * from, real searches from query_logs, and the pools of valid ids. The database is only used to choose inputs
 * here, never to judge the app.
 */
final class Sampler
{
    public const ANCHOR_LIMIT = 20000;

    /**
     * @var array<string, list<array<string, mixed>>>
     */
    private array $recordCache = [];

    /**
     * @var array<string, bool>
     */
    private array $anchorOk = [];

    /**
     * @var array<string, bool>
     */
    private array $substanceKnown = [];

    /**
     * @var ?list<int>
     */
    private ?array $files = null;

    /**
     * @var ?list<int>
     */
    private ?array $rare = null;

    /**
     * @var ?list<int>
     */
    private ?array $substances = null;

    /**
     * @var ?list<int>
     */
    private ?array $hidden = null;

    /**
     * @var ?array<int, array{min: float, max: float}>
     */
    private ?array $quality = null;

    /**
     * @var array<int, list<int>>
     */
    private array $categoriesOf = [];

    /**
     * @var array<int, list<int>>
     */
    private array $sourcesOf = [];

    public int $substanceMin = 1;

    public int $substanceMax = 1;

    public function __construct(private readonly Reference $ref, private readonly int $seed) {}

    /**
     * Pools of ids the form offers (read from the served filter page) plus the module files and the year range.
     */
    public function buildPools(string $filterBody): Pools
    {
        $offered = [];
        preg_match_all('#<script type="application/json" x-ref="options">(.*?)</script>\s*<input type="hidden" name="([A-Za-z]+)"#s', $filterBody, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $items = json_decode($match[1], true);
            if (! is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                $offered[$match[2]][(string) (int) $item['value']] = true;
            }
        }
        preg_match_all('#name="categoriesSearch\[\]"\s+value="(\d+)"#', $filterBody, $categories);
        foreach ($categories[1] as $id) {
            $offered['categoriesSearch'][(string) (int) $id] = true;
        }
        foreach ($this->ref->column('SELECT id FROM files WHERE database_entity_id = 2') as $id) {
            $offered['fileSearch'][(string) (int) $id] = true;
        }

        $minYear = Config::int('FUZZ_YEAR_MIN', 0);
        if ($minYear <= 0) {
            $minYear = (int) $this->ref->scalar('SELECT min(sampling_date_year) FROM empodat_main WHERE sampling_date_year >= 1');
        }

        $range = $this->ref->rows('SELECT min(id) AS lo, max(id) AS hi FROM susdat_substances')[0];
        $this->substanceMin = (int) $range['lo'];
        $this->substanceMax = (int) $range['hi'];

        $known = &$this->substanceKnown;
        $ref = $this->ref;
        $exist = static function (array $ids) use (&$known, $ref): bool {
            $unknown = [];
            foreach ($ids as $id) {
                if (strlen($id) > 18) {
                    return false;
                }
                if (! isset($known[$id])) {
                    $unknown[] = $id;
                }
            }
            if ($unknown !== []) {
                $found = $ref->column('SELECT id FROM susdat_substances WHERE id = ANY (?::bigint[])', ['{'.implode(',', $unknown).'}']);
                $foundSet = array_flip(array_map('strval', $found));
                foreach ($unknown as $id) {
                    $known[$id] = isset($foundSet[$id]);
                }
            }
            foreach ($ids as $id) {
                if (! $known[$id]) {
                    return false;
                }
            }

            return true;
        };

        return new Pools($offered, $minYear, (int) date('Y'), $exist);
    }

    /**
     * Small, verified anchor: a file or a substance with few records, so a search stays fast.
     *
     * @return ?array{type: string, id: int}
     */
    public function anchor(Randomizer $rng, ?string $avoidType = null): ?array
    {
        $types = array_values(array_diff($rng->getInt(1, 100) <= 65 ? ['file', 'substance'] : ['substance', 'file'], $avoidType === null ? [] : [$avoidType]));
        foreach ($types as $type) {
            $list = $type === 'file' ? $this->smallFiles() : $this->rareSubstances();
            for ($try = 0; $try < 12 && $list !== []; $try++) {
                $id = $list[$rng->getInt(0, count($list) - 1)];
                if ($this->verified($type, $id)) {
                    return ['type' => $type, 'id' => $id];
                }
            }
        }

        return null;
    }

    private function verified(string $type, int $id): bool
    {
        $key = $type.':'.$id;
        if (! isset($this->anchorOk[$key])) {
            $column = $type === 'file' ? 'file_id' : 'substance_id';
            $count = (int) $this->ref->scalar("SELECT count(*) FROM (SELECT 1 FROM empodat_main WHERE {$column} = ? LIMIT ".(self::ANCHOR_LIMIT + 1).') t', [$id]);
            $this->anchorOk[$key] = $count > 0 && $count <= self::ANCHOR_LIMIT;
        }

        return $this->anchorOk[$key];
    }

    /**
     * Existing substance ids: the lowest, the highest and a spread of others.
     *
     * @return list<int>
     */
    public function substanceIds(): array
    {
        return $this->substances ??= array_values(array_unique(array_merge(
            [$this->substanceMin, $this->substanceMax],
            array_map('intval', $this->ref->column('SELECT id FROM susdat_substances ORDER BY md5(id::text || ?) LIMIT 60', [(string) $this->seed]))
        )));
    }

    /**
     * @return list<int>
     */
    public function smallFiles(): array
    {
        return $this->files ??= array_map('intval', $this->ref->column(
            'SELECT id FROM files WHERE database_entity_id = 2 AND is_deleted IS NOT TRUE AND is_protected IS NOT TRUE AND coalesce(number_of_records, 0) BETWEEN 1 AND '.self::ANCHOR_LIMIT.' ORDER BY md5(id::text || ?) LIMIT 80',
            [(string) $this->seed]
        ));
    }

    /**
     * Files the anonymous user must not see (protected or deleted).
     *
     * @return list<int>
     */
    public function hiddenFiles(): array
    {
        return $this->hidden ??= array_map('intval', $this->ref->column(
            'SELECT id FROM files WHERE database_entity_id = 2 AND (is_deleted IS TRUE OR is_protected IS TRUE) AND coalesce(number_of_records, 0) BETWEEN 1 AND '.self::ANCHOR_LIMIT.' ORDER BY md5(id::text || ?) LIMIT 12',
            [(string) $this->seed]
        ));
    }

    /**
     * @return list<int>
     */
    public function rareSubstances(): array
    {
        if ($this->rare === null) {
            $this->rare = array_map('intval', $this->ref->column(
                'SELECT substance_id FROM empodat_main TABLESAMPLE SYSTEM (0.02) REPEATABLE ('.(int) $this->seed.') WHERE substance_id IS NOT NULL GROUP BY substance_id HAVING count(*) <= 3 LIMIT 120'
            ));
        }

        return $this->rare;
    }

    /**
     * Sample records of an anchor with the values a user could pick for every filter.
     *
     * @return list<array<string, mixed>>
     */
    public function records(string $type, int $id): array
    {
        $key = $type.':'.$id;
        if (! isset($this->recordCache[$key])) {
            $column = $type === 'file' ? 'm.file_id' : 'm.substance_id';
            $this->recordCache[$key] = $this->ref->rows(
                'SELECT m.id, m.substance_id, m.matrix_id, m.file_id, m.concentration_indicator_id, m.sampling_date_year AS year, s.country_id, am.analytical_method_id, am.rating, ds.type_data_source_id, ds.organisation_id, ds.laboratory1_id '
                .'FROM empodat_main m LEFT JOIN empodat_stations s ON s.id = m.station_id LEFT JOIN empodat_analytical_methods am ON am.id = m.method_id LEFT JOIN empodat_data_sources ds ON ds.id = m.data_source_id '
                ."WHERE {$column} = ? ORDER BY md5(m.id::text || ?) LIMIT 150",
                [$id, (string) $this->seed]
            );
        }

        return $this->recordCache[$key];
    }

    /**
     * Typical values per field taken from one random record of the anchor.
     *
     * @return array<string, list<int>>
     */
    public function typical(string $type, int $id, Randomizer $rng): array
    {
        $records = $this->records($type, $id);
        if ($records === []) {
            return [];
        }
        $row = $records[$rng->getInt(0, count($records) - 1)];
        $map = [
            'substances' => 'substance_id', 'matrixSearch' => 'matrix_id', 'fileSearch' => 'file_id',
            'concentrationIndicatorSearch' => 'concentration_indicator_id', 'countrySearch' => 'country_id',
            'analyticalMethodSearch' => 'analytical_method_id', 'typeDataSourcesSearch' => 'type_data_source_id',
            'dataSourceOrganisationSearch' => 'organisation_id', 'dataSourceLaboratorySearch' => 'laboratory1_id',
        ];
        $typical = [];
        foreach ($map as $field => $column) {
            if ($row[$column] !== null) {
                $typical[$field] = [(int) $row[$column]];
            }
        }
        if ($row['year'] !== null) {
            $typical['year'] = [(int) $row['year']];
        }
        if ($row['substance_id'] !== null) {
            $substance = (int) $row['substance_id'];
            $categories = $this->categoriesOf[$substance] ??= array_map('intval', $this->ref->column('SELECT category_id FROM susdat_category_substance WHERE substance_id = ? LIMIT 10', [$substance]));
            $sources = $this->sourcesOf[$substance] ??= array_map('intval', $this->ref->column('SELECT source_id FROM susdat_source_substance WHERE substance_id = ? LIMIT 10', [$substance]));
            if ($categories !== []) {
                $typical['categoriesSearch'] = [$categories[0]];
            }
            if ($sources !== []) {
                $typical['sourceSearch'] = [$sources[0]];
            }
        }
        if ($row['rating'] !== null) {
            foreach ($this->quality() as $qualityId => $range) {
                if ((float) $row['rating'] >= $range['min'] && (float) $row['rating'] < $range['max']) {
                    $typical['qualityAnalyticalMethodsSearch'] = [$qualityId];
                }
            }
        }

        return $typical;
    }

    /**
     * @return array<int, array{min: float, max: float}>
     */
    private function quality(): array
    {
        if ($this->quality === null) {
            $this->quality = [];
            foreach ($this->ref->rows('SELECT id, min_rating, max_rating FROM list_quality_empodat_analytical_methods') as $row) {
                $this->quality[(int) $row['id']] = ['min' => (float) $row['min_rating'], 'max' => (float) $row['max_rating']];
            }
        }

        return $this->quality;
    }

    /**
     * Distinct values of one dimension among the sample records of an anchor.
     *
     * @return list<int>
     */
    public function distinct(string $type, int $id, string $dimension): array
    {
        $column = ['countrySearch' => 'country_id', 'matrixSearch' => 'matrix_id', 'substances' => 'substance_id', 'year' => 'year'][$dimension];
        $values = [];
        foreach ($this->records($type, $id) as $row) {
            if ($row[$column] !== null) {
                $values[(int) $row[$column]] = true;
            }
        }
        $values = array_keys($values);
        sort($values);

        return $values;
    }

    /**
     * Real EMPODAT searches from query_logs, converted to the pairs the form sends.
     *
     * @return list<list<array{0: string, 1: string}>>
     */
    public function seeds(): array
    {
        $rows = $this->ref->column("SELECT content FROM query_logs WHERE database_key = 'empodat' AND actual_count IS NOT NULL AND actual_count <= ".self::ANCHOR_LIMIT.' ORDER BY id DESC LIMIT 400');
        if (count($rows) < 20) {
            $rows = $this->ref->column("SELECT content FROM query_logs WHERE database_key = 'empodat' AND (content::jsonb #>> '{request,substances,0}') IS NOT NULL ORDER BY id DESC LIMIT 200");
        }
        $seeds = [];
        foreach ($rows as $content) {
            $request = json_decode((string) $content, true)['request'] ?? null;
            if (! is_array($request)) {
                continue;
            }
            $pairs = [];
            foreach (Spec::LIST_FIELDS as $field) {
                $value = $request[$field] ?? [];
                if (is_array($value) && $value !== []) {
                    $pairs[] = [$field, json_encode(array_map('strval', array_values($value)))];
                }
            }
            if (is_array($request['substances'] ?? null)) {
                foreach ($request['substances'] as $substance) {
                    $pairs[] = ['substances[]', (string) $substance];
                }
            }
            foreach (['year_from', 'year_to', 'displayOption'] as $field) {
                if (isset($request[$field]) && is_scalar($request[$field]) && (string) $request[$field] !== '') {
                    $pairs[] = [$field, (string) $request[$field]];
                }
            }
            if ($pairs !== []) {
                $seeds[] = $pairs;
            }
        }

        return $seeds;
    }
}
