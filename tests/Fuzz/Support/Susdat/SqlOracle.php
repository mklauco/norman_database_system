<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use PDOException;
use RuntimeException;
use Tests\Fuzz\Support\Reference;

/**
 * The read-only SQL reference of the SUSDAT search: the correct count, page and suggestion list for a request,
 * written from the meaning of each filter and not from the application query.
 *
 * A "sem" (semantic) array describes a good search: type (category, source, substance, none), ids, col (index
 * 0-9 of the order column, null for the default code ascending), dir (0 asc, 1 desc) and page.
 */
final class SqlOracle
{
    /**
     * Order column by index, as the result table shows them (index 0 is the icon column, sorted by id).
     */
    public const COLUMNS = ['id', 'code', 'name', 'cas_number', 'stdinchikey', 'dtxid', 'pubchem_cid', 'molecular_formula', 'smiles', 'mass_iso'];

    public const SUGGESTION_TYPES = ['name', 'cas_number', 'stdinchikey', 'code'];

    public function __construct(private readonly Reference $ref) {}

    /**
     * The flat category branch is the only one implemented; the three-level use-category tree is not.
     */
    public function assertFlatCategories(): void
    {
        $tables = (int) $this->ref->scalar("SELECT count(*) FROM information_schema.tables WHERE table_name = 'susdat_use_categories'");
        if ($tables === 0) {
            return;
        }
        $rows = (int) $this->ref->scalar('SELECT count(*) FROM susdat_use_categories');
        if ($rows > 0) {
            throw new RuntimeException('susdat_use_categories has '.$rows.' rows: the application uses the three-level use-category tree for the category filter. This fuzz test only implements the reference for the flat susdat_categories branch (use categories empty), so it cannot judge the category cases. Aborting.');
        }
    }

    /**
     * Facts about the data the plan is built from.
     *
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        $categories = $this->ref->rows('SELECT c.id, count(DISTINCT s.id) AS n FROM susdat_categories c LEFT JOIN susdat_category_substance cs ON cs.category_id = c.id LEFT JOIN susdat_substances s ON s.id = cs.substance_id AND s.deleted_at IS NULL GROUP BY c.id ORDER BY c.id');
        $sources = $this->ref->rows('SELECT r.id, count(DISTINCT s.id) AS n FROM suspect_list_exchange_sources r LEFT JOIN susdat_source_substance ss ON ss.source_id = r.id LEFT JOIN susdat_substances s ON s.id = ss.substance_id AND s.deleted_at IS NULL WHERE CAST(r."show" AS text) IN (\'1\', \'t\', \'true\') AND r."order" IS NOT NULL GROUP BY r.id ORDER BY r.id');
        $named = $this->ref->rows("SELECT lower(name) AS n, min(id) AS id FROM susdat_substances WHERE deleted_at IS NULL AND lower(name) IN ('ibuprofen', 'ibuprofenol') GROUP BY lower(name)");
        $byName = [];
        foreach ($named as $row) {
            $byName[(string) $row['n']] = (int) $row['id'];
        }
        $sample = $this->ref->rows("SELECT id, name, cas_number, stdinchikey, code::text AS code FROM susdat_substances WHERE deleted_at IS NULL AND lower(name) = 'ibuprofen' AND cas_number IS NOT NULL AND stdinchikey IS NOT NULL ORDER BY id LIMIT 1");
        if ($sample === []) {
            $sample = $this->ref->rows('SELECT id, name, cas_number, stdinchikey, code::text AS code FROM susdat_substances WHERE deleted_at IS NULL AND length(name) BETWEEN 8 AND 40 AND cas_number IS NOT NULL AND stdinchikey IS NOT NULL AND code IS NOT NULL ORDER BY id LIMIT 1');
        }
        $deleted = $this->ref->scalar('SELECT id FROM susdat_substances WHERE deleted_at IS NOT NULL ORDER BY id LIMIT 1');

        return [
            'categories' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'n' => (int) $r['n']], $categories),
            'sources' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'n' => (int) $r['n']], $sources),
            'maxCategoryId' => (int) $this->ref->scalar('SELECT coalesce(max(id), 0) FROM susdat_categories'),
            'maxSourceId' => (int) $this->ref->scalar('SELECT coalesce(max(id), 0) FROM suspect_list_exchange_sources'),
            'maxSubstanceId' => (int) $this->ref->scalar('SELECT coalesce(max(id), 0) FROM susdat_substances'),
            'total' => (int) $this->ref->scalar('SELECT count(*) FROM susdat_substances WHERE deleted_at IS NULL'),
            'deletedId' => $deleted === false || $deleted === null ? null : (int) $deleted,
            'substanceIds' => array_map('intval', $this->ref->column('SELECT id FROM susdat_substances WHERE deleted_at IS NULL AND id % 211 = 0 ORDER BY id LIMIT 400')),
            'ibuprofen' => $byName['ibuprofen'] ?? null,
            'ibuprofenol' => $byName['ibuprofenol'] ?? null,
            'sample' => $sample[0] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $sem
     */
    public function count(array $sem): ?int
    {
        return $this->guard(function () use ($sem): int {
            [$where, $params] = $this->where($sem);

            return (int) $this->ref->scalar('SELECT count(*) FROM susdat_substances s WHERE '.$where, $params);
        });
    }

    public function total(): ?int
    {
        return $this->count(['type' => 'none']);
    }

    /**
     * The expected page ordered by the chosen column with id as tiebreak.
     *
     * @param  array<string, mixed>  $sem
     * @return ?list<array{id: int, code: string, key: ?string}>
     */
    public function page(array $sem): ?array
    {
        return $this->guard(function () use ($sem): array {
            [$where, $params] = $this->where($sem);
            $column = $this->column($sem);
            $direction = (int) ($sem['dir'] ?? 0) === 1 ? 'DESC' : 'ASC';
            $offset = (max(1, (int) ($sem['page'] ?? 1)) - 1) * Settings::PAGE_SIZE;
            $params[] = $offset;
            $rows = $this->ref->rows("SELECT s.id, s.code::text AS code, s.{$column}::text AS k FROM susdat_substances s WHERE {$where} ORDER BY s.{$column} {$direction}, s.id ASC LIMIT ".Settings::PAGE_SIZE.' OFFSET ?', $params);

            return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'key' => $r['k'] === null ? null : (string) $r['k']], $rows);
        });
    }

    /**
     * Sort keys of the given ids that belong to the search result.
     *
     * @param  array<string, mixed>  $sem
     * @param  list<int>  $ids
     * @return ?array<int, array{code: string, key: ?string}>
     */
    public function keysFor(array $sem, array $ids): ?array
    {
        return $this->guard(function () use ($sem, $ids): array {
            [$where, $params] = $this->where($sem);
            $column = $this->column($sem);
            $params[] = $this->pgArray($ids);
            $rows = $this->ref->rows("SELECT s.id, s.code::text AS code, s.{$column}::text AS k FROM susdat_substances s WHERE {$where} AND s.id = ANY(CAST(? AS bigint[]))", $params);
            $map = [];
            foreach ($rows as $r) {
                $map[(int) $r['id']] = ['code' => (string) $r['code'], 'key' => $r['k'] === null ? null : (string) $r['k']];
            }

            return $map;
        });
    }

    public function columnName(array $sem): string
    {
        return $this->column($sem);
    }

    /**
     * The correct suggestion ids for the interactive substance box: only for a term longer than 2 characters,
     * case-insensitive, every character literal (also % and _), a trailing % switches contains to starts-with,
     * ordered by id, at most 50, deleted substances excluded. The StdInChIKey is an exact identifier lookup
     * (as the component does); for the code a leading NS is dropped (as the component does).
     *
     * @return ?list<int>
     */
    public function suggestions(string $type, string $term): ?array
    {
        $startsWith = str_ends_with($term, '%');
        $core = $startsWith ? substr($term, 0, -1) : $term;
        if (mb_strlen($core) <= 2 || str_contains($core, "\0") || ! in_array($type, self::SUGGESTION_TYPES, true)) {
            return [];
        }
        if ($type === 'code' && strtoupper(substr($core, 0, 2)) === 'NS') {
            $core = substr($core, 2);
        }
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $core);
        $pattern = match (true) {
            $type === 'stdinchikey' => $escaped,
            $startsWith => $escaped.'%',
            default => '%'.$escaped.'%',
        };

        return $this->guard(fn (): array => array_map('intval', $this->ref->column("SELECT id FROM susdat_substances WHERE deleted_at IS NULL AND {$type}::text ILIKE ? ESCAPE '!' ORDER BY id ASC LIMIT 50", [$pattern])));
    }

    /**
     * Row counts of the tables the search reads, to prove that nothing was changed by the run.
     *
     * @return array<string, string>
     */
    public function integrity(): array
    {
        $out = [];
        foreach (['susdat_substances', 'susdat_categories', 'susdat_category_substance', 'susdat_source_substance', 'suspect_list_exchange_sources'] as $table) {
            $out[$table] = (string) $this->ref->scalar("SELECT count(*) FROM {$table}");
        }
        $out['susdat_substances.max(updated_at)'] = (string) $this->ref->scalar('SELECT max(updated_at) FROM susdat_substances');
        $out['susdat_substances.deleted'] = (string) $this->ref->scalar('SELECT count(*) FROM susdat_substances WHERE deleted_at IS NOT NULL');

        return $out;
    }

    /**
     * @param  array<string, mixed>  $sem
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(array $sem): array
    {
        $where = ['s.deleted_at IS NULL'];
        $params = [];
        $ids = array_map('intval', $sem['ids'] ?? []);
        switch ($sem['type'] ?? 'none') {
            case 'category':
                $where[] = 'EXISTS (SELECT 1 FROM susdat_category_substance x WHERE x.substance_id = s.id AND x.category_id = ANY(CAST(? AS bigint[])))';
                $params[] = $this->pgArray($ids);
                break;
            case 'source':
                $where[] = 'EXISTS (SELECT 1 FROM susdat_source_substance x WHERE x.substance_id = s.id AND x.source_id = ANY(CAST(? AS bigint[])))';
                $params[] = $this->pgArray($ids);
                break;
            case 'substance':
                $where[] = 's.id = ANY(CAST(? AS bigint[]))';
                $params[] = $this->pgArray($ids);
                break;
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @param  array<string, mixed>  $sem
     */
    private function column(array $sem): string
    {
        $col = $sem['col'] ?? null;

        return $col === null ? 'code' : self::COLUMNS[(int) $col];
    }

    /**
     * @param  list<int>  $ids
     */
    private function pgArray(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }

    /**
     * @template T
     *
     * @param  callable(): T  $query
     * @return ?T
     */
    private function guard(callable $query): mixed
    {
        try {
            return $query();
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? '') === '57014') {
                $this->ref->timeouts++;
            }

            return null;
        }
    }
}
