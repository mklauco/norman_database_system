<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use PDO;
use PDOException;

/**
 * The read-only SQL reference: the correct count and the first record ids for a good request, written from the
 * documented visibility rules and the meaning of each filter, not from the application query.
 */
final class Reference
{
    public const PAGE_SIZE = 200;

    public int $timeouts = 0;

    public readonly string $description;

    private PDO $pdo;

    public function __construct()
    {
        $env = Config::dotenv();
        $host = Config::env('FUZZ_DB_HOST', $env['DB_HOST'] ?? '127.0.0.1');
        $port = Config::env('FUZZ_DB_PORT', $env['DB_PORT'] ?? '5432');
        $name = Config::env('FUZZ_DB_NAME', $env['DB_DATABASE'] ?? '');
        $user = Config::env('FUZZ_DB_USER', $env['DB_USERNAME'] ?? '');
        $pass = Config::env('FUZZ_DB_PASSWORD', $env['DB_PASSWORD'] ?? '');

        $this->pdo = new PDO("pgsql:host={$host};port={$port};dbname={$name}", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('SET default_transaction_read_only = on');
        $this->pdo->exec('SET statement_timeout = '.Config::refTimeoutMs());
        $this->description = "pgsql://{$user}@{$host}:{$port}/{$name} (read-only session)";
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param  list<mixed>  $params
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /**
     * @param  list<mixed>  $params
     * @return list<mixed>
     */
    public function column(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @param  list<mixed>  $params
     */
    public function scalar(string $sql, array $params = []): mixed
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }

    public function hasQueryLogColumn(string $column): bool
    {
        return (int) $this->scalar("SELECT count(*) FROM information_schema.columns WHERE table_name = 'query_logs' AND column_name = ?", [$column]) > 0;
    }

    public function actorByEmail(string $email, string $label): ?Actor
    {
        $id = $this->scalar('SELECT id FROM users WHERE lower(email) = lower(?)', [$email]);
        if ($id === false || $id === null) {
            return null;
        }
        $roles = $this->column("SELECT r.name FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id WHERE mr.model_id = ? AND mr.model_type ILIKE '%User'", [(int) $id]);

        return new Actor($label, (int) $id, array_map('strval', $roles));
    }

    /**
     * Correct total of matching records, or null when the reference query ran into its own timeout.
     *
     * @param  array<string, mixed>  $sem
     */
    public function count(array $sem, Actor $actor): ?int
    {
        return $this->guarded(fn (): int => (int) $this->scalar('SELECT count(*) FROM empodat_main m WHERE '.$this->where($sem, $actor)));
    }

    /**
     * @param  array<string, mixed>  $sem
     * @return ?list<int>
     */
    public function ids(array $sem, Actor $actor, int $page = 1): ?array
    {
        $offset = ($page - 1) * self::PAGE_SIZE;

        return $this->guarded(fn (): array => array_map('intval', $this->column(
            'SELECT m.id FROM empodat_main m WHERE '.$this->where($sem, $actor).' ORDER BY m.id LIMIT '.self::PAGE_SIZE.' OFFSET '.$offset
        )));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $run
     * @return ?T
     */
    private function guarded(callable $run): mixed
    {
        try {
            return $run();
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? '') === '57014') {
                $this->timeouts++;

                return null;
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $sem
     */
    public function where(array $sem, Actor $actor): string
    {
        $parts = [];
        $visibility = $this->visibility($actor);
        if ($visibility !== null) {
            $parts[] = $visibility;
        }

        /** @var array<string, list<int>> $lists */
        $lists = $sem['lists'];
        $in = static fn (array $ids): string => implode(',', array_map('intval', $ids));

        if (($sem['substances'] ?? []) !== []) {
            $parts[] = 'm.substance_id IN ('.$in($sem['substances']).')';
        }
        if (($lists['countrySearch'] ?? []) !== []) {
            $parts[] = 'EXISTS (SELECT 1 FROM empodat_stations s WHERE s.id = m.station_id AND s.country_id IN ('.$in($lists['countrySearch']).'))';
        }
        if (($lists['matrixSearch'] ?? []) !== []) {
            $parts[] = 'm.matrix_id IN ('.$in($lists['matrixSearch']).')';
        }
        if (($lists['sourceSearch'] ?? []) !== []) {
            $parts[] = 'EXISTS (SELECT 1 FROM susdat_substances su JOIN susdat_source_substance ss ON ss.substance_id = su.id WHERE su.id = m.substance_id AND ss.source_id IN ('.$in($lists['sourceSearch']).'))';
        }
        if (($lists['categoriesSearch'] ?? []) !== []) {
            $parts[] = 'EXISTS (SELECT 1 FROM susdat_substances su JOIN susdat_category_substance cs ON cs.substance_id = su.id WHERE su.id = m.substance_id AND cs.category_id IN ('.$in($lists['categoriesSearch']).'))';
        }
        if (($lists['concentrationIndicatorSearch'] ?? []) !== []) {
            $parts[] = 'm.concentration_indicator_id IN ('.$in($lists['concentrationIndicatorSearch']).')';
        }

        $sourceConditions = [];
        if (($lists['typeDataSourcesSearch'] ?? []) !== []) {
            $sourceConditions[] = 'ds.type_data_source_id IN ('.$in($lists['typeDataSourcesSearch']).')';
        }
        if (($lists['dataSourceLaboratorySearch'] ?? []) !== []) {
            $ids = $in($lists['dataSourceLaboratorySearch']);
            $sourceConditions[] = "(ds.laboratory1_id IN ({$ids}) OR EXISTS (SELECT 1 FROM empodat_data_source_groups g WHERE g.data_source_id = ds.id AND g.laboratory1_id IN ({$ids})))";
        }
        if (($lists['dataSourceOrganisationSearch'] ?? []) !== []) {
            $ids = $in($lists['dataSourceOrganisationSearch']);
            $sourceConditions[] = "(ds.organisation_id IN ({$ids}) OR EXISTS (SELECT 1 FROM empodat_data_source_groups g WHERE g.data_source_id = ds.id AND g.organisation_id IN ({$ids})))";
        }
        if ($sourceConditions !== []) {
            $parts[] = 'm.data_source_id IN (SELECT ds.id FROM empodat_data_sources ds WHERE '.implode(' AND ', $sourceConditions).')';
        }

        if (($lists['analyticalMethodSearch'] ?? []) !== []) {
            $parts[] = 'EXISTS (SELECT 1 FROM empodat_analytical_methods am WHERE am.id = m.method_id AND am.analytical_method_id IN ('.$in($lists['analyticalMethodSearch']).'))';
        }
        if (($lists['qualityAnalyticalMethodsSearch'] ?? []) !== []) {
            $ranges = $this->rows('SELECT min_rating, max_rating FROM list_quality_empodat_analytical_methods WHERE id IN ('.$in($lists['qualityAnalyticalMethodsSearch']).')');
            $any = array_map(static fn (array $r): string => '(am.rating >= '.(float) $r['min_rating'].' AND am.rating < '.(float) $r['max_rating'].')', $ranges);
            if ($any !== []) {
                $parts[] = 'EXISTS (SELECT 1 FROM empodat_analytical_methods am WHERE am.id = m.method_id AND ('.implode(' OR ', $any).'))';
            }
        }
        if (($lists['fileSearch'] ?? []) !== []) {
            $parts[] = 'm.file_id IN ('.$in($lists['fileSearch']).')';
        }
        if ($sem['year_from'] !== null) {
            $parts[] = 'm.sampling_date_year >= '.(int) $sem['year_from'];
        }
        if ($sem['year_to'] !== null) {
            $parts[] = 'm.sampling_date_year <= '.(int) $sem['year_to'];
        }

        if ($actor->isAdmin()) {
            $from = $this->truthyId($sem['id_from'] ?? null);
            $to = $this->truthyId($sem['id_to'] ?? null);
            if ($from !== null) {
                $parts[] = 'm.id >= '.$from;
            }
            if ($to !== null) {
                $parts[] = 'm.id <= '.$to;
            }
        }

        return $parts === [] ? 'TRUE' : implode(' AND ', $parts);
    }

    private function truthyId(mixed $value): ?string
    {
        return is_string($value) && $value !== '' && $value !== '0' ? $value : null;
    }

    /**
     * Records of files hidden from the actor are not visible. Null means everything is visible.
     */
    public function visibility(Actor $actor): ?string
    {
        if ($actor->isSuper()) {
            return null;
        }
        $hidden = 'hf.is_deleted = true';
        if (! $actor->seesProtected()) {
            if ($actor->isAnonymous()) {
                $hidden .= ' OR hf.is_protected = true';
            } else {
                $hidden .= ' OR (hf.is_protected = true AND NOT EXISTS (SELECT 1 FROM project_user pu WHERE pu.project_id = hf.project_id AND pu.user_id = '.(int) $actor->userId.'))';
            }
        }

        return "NOT EXISTS (SELECT 1 FROM files hf WHERE hf.id = m.file_id AND ({$hidden}))";
    }
}
