<?php

declare(strict_types=1);

namespace Tests\Fuzz;

use Dotenv\Dotenv;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Black-box fuzz test of the EMPODAT search form (GET /empodat/search/filter and /empodat/search/search).
 *
 * Every combination is sent as a real HTTP request to a running instance of the app, never in-process.
 * Valid combinations are compared with an independent reference computed in plain SQL, read-only, against
 * the same database the served app uses (taken from the project's .env, never from phpunit.xml). Malformed
 * input must never produce a 5xx. A candidate finding is reported only when an identical second request
 * shows the same result.
 *
 * Run (not part of the default suite, only when the path is given explicitly):
 *   FUZZ_ITERATIONS=300 vendor/bin/phpunit -c tests/Fuzz/phpunit.xml
 *
 * Environment: FUZZ_BASE_URL (http://127.0.0.1:8001), FUZZ_HOST (nds.mkassets.sk, passes trustHosts),
 * FUZZ_SEED (20261214), FUZZ_ITERATIONS (100), FUZZ_ONLY (replay one iteration), FUZZ_MALFORMED_RATIO (0.25),
 * FUZZ_TIMEOUT (request timeout, seconds, 120), FUZZ_REF_TIMEOUT_MS (reference query timeout, 15000),
 * FUZZ_DB_HOST / FUZZ_DB_PORT / FUZZ_DB_NAME / FUZZ_DB_USER / FUZZ_DB_PASSWORD (override of the .env values).
 *
 * Note that the app itself logs every search into query_logs; the test never writes.
 */
final class EmpodatSearchFuzzTest extends TestCase
{
    private const MULTISELECT_FIELDS = [
        'countrySearch', 'matrixSearch', 'sourceSearch', 'concentrationIndicatorSearch',
        'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch',
        'analyticalMethodSearch', 'qualityAnalyticalMethodsSearch',
    ];

    private const PROBE_CAP = 50000;

    private static PDO $pdo;

    private static string $dbDescription = '';

    private static string $baseUrl;

    private static string $host;

    private static int $timeout;

    private static int $refTimeoutMs;

    /** @var array<string, list<int>> options offered by the real filter form, per field name */
    private static array $pools = [];

    /** @var list<int> */
    private static array $rareSubstances = [];

    /** @var list<int> */
    private static array $commonSubstances = [];

    /** @var list<int> */
    private static array $randomSubstances = [];

    /** @var list<int> */
    private static array $fileIds = [];

    /** @var list<array{id: int, organisation_id: ?int, laboratory1_id: ?int, type_data_source_id: ?int}> */
    private static array $dataSources = [];

    /** @var array<int, array{min: float, max: float}> */
    private static array $quality = [];

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $env = Dotenv::parse((string) file_get_contents($root.'/.env'));

        $dbHost = (string) (getenv('FUZZ_DB_HOST') ?: ($env['DB_HOST'] ?? '127.0.0.1'));
        $dbPort = (string) (getenv('FUZZ_DB_PORT') ?: ($env['DB_PORT'] ?? '5432'));
        $dbName = (string) (getenv('FUZZ_DB_NAME') ?: ($env['DB_DATABASE'] ?? ''));
        $dbUser = (string) (getenv('FUZZ_DB_USER') ?: ($env['DB_USERNAME'] ?? ''));
        $dbPass = (string) (getenv('FUZZ_DB_PASSWORD') ?: ($env['DB_PASSWORD'] ?? ''));

        self::$pdo = new PDO("pgsql:host={$dbHost};port={$dbPort};dbname={$dbName}", $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        self::$pdo->exec('SET default_transaction_read_only = on');
        self::$dbDescription = "pgsql://{$dbUser}@{$dbHost}:{$dbPort}/{$dbName}";

        self::$baseUrl = rtrim((string) (getenv('FUZZ_BASE_URL') ?: 'http://127.0.0.1:8001'), '/');
        self::$host = (string) (getenv('FUZZ_HOST') ?: 'nds.mkassets.sk');
        self::$timeout = (int) (getenv('FUZZ_TIMEOUT') ?: 120);
        self::$refTimeoutMs = (int) (getenv('FUZZ_REF_TIMEOUT_MS') ?: 15000);

        self::loadFixtures();
    }

    /**
     * Reads the values the real form offers (from the served filter page) and the ids that exist in the data.
     */
    private static function loadFixtures(): void
    {
        $response = self::httpGet('/empodat/search/filter');
        self::assertSame(200, $response['status'], 'The filter page must be reachable at '.self::$baseUrl.' ('.($response['error'] ?? 'no error').')');

        $body = $response['body'];
        preg_match_all('#<script type="application/json" x-ref="options">(.*?)</script>\s*<input type="hidden" name="([A-Za-z]+)"#s', $body, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $items = json_decode($match[1], true);
            self::assertIsArray($items, "Options of {$match[2]} are not JSON");
            self::$pools[$match[2]] = array_values(array_map(static fn (array $item): int => (int) $item['value'], $items));
        }
        preg_match_all('#name="categoriesSearch\[\]"\s+value="(\d+)"#', $body, $categories);
        self::$pools['categoriesSearch'] = array_map('intval', $categories[1]);

        $expected = array_merge(self::MULTISELECT_FIELDS, ['categoriesSearch']);
        foreach ($expected as $field) {
            self::assertNotEmpty(self::$pools[$field] ?? [], "The filter form no longer offers field {$field}: the fuzzer is out of date");
        }
        foreach (['year_from', 'year_to', 'displayOption'] as $field) {
            self::assertStringContainsString('name="'.$field.'"', $body, "The filter form no longer has field {$field}");
        }

        $sample = self::$pdo->query('SELECT substance_id, count(*) AS c FROM empodat_main TABLESAMPLE SYSTEM (0.02) GROUP BY substance_id')->fetchAll();
        foreach ($sample as $row) {
            if ($row['substance_id'] === null) {
                continue;
            }
            if ((int) $row['c'] <= 3) {
                self::$rareSubstances[] = (int) $row['substance_id'];
            } else {
                self::$commonSubstances[] = (int) $row['substance_id'];
            }
        }
        if (self::$rareSubstances === []) {
            self::$rareSubstances = self::$commonSubstances;
        }
        self::$randomSubstances = array_map('intval', self::$pdo->query('SELECT id FROM susdat_substances ORDER BY random() LIMIT 40')->fetchAll(PDO::FETCH_COLUMN));
        self::$fileIds = array_map('intval', self::$pdo->query('SELECT id FROM files')->fetchAll(PDO::FETCH_COLUMN));

        foreach (self::$pdo->query('SELECT id, organisation_id, laboratory1_id, type_data_source_id FROM empodat_data_sources ORDER BY random() LIMIT 200')->fetchAll() as $row) {
            self::$dataSources[] = [
                'id' => (int) $row['id'],
                'organisation_id' => $row['organisation_id'] === null ? null : (int) $row['organisation_id'],
                'laboratory1_id' => $row['laboratory1_id'] === null ? null : (int) $row['laboratory1_id'],
                'type_data_source_id' => $row['type_data_source_id'] === null ? null : (int) $row['type_data_source_id'],
            ];
        }
        foreach (self::$pdo->query('SELECT id, min_rating, max_rating FROM list_quality_empodat_analytical_methods')->fetchAll() as $row) {
            self::$quality[(int) $row['id']] = ['min' => (float) $row['min_rating'], 'max' => (float) $row['max_rating']];
        }
        self::assertNotEmpty(self::$rareSubstances, 'No substances found in empodat_main');
    }

    public function test_search_form_fuzz(): void
    {
        $iterations = (int) (getenv('FUZZ_ITERATIONS') ?: 100);
        $seed = (int) (getenv('FUZZ_SEED') ?: 20261214);
        $only = getenv('FUZZ_ONLY');
        $ratio = (float) (getenv('FUZZ_MALFORMED_RATIO') ?: 0.25);

        fwrite(STDOUT, sprintf(
            "\nEMPODAT fuzz: seed=%d iterations=%d base=%s host=%s\nReference DB: %s (read-only session)\n",
            $seed,
            $iterations,
            self::$baseUrl,
            self::$host,
            self::$dbDescription
        ));

        $this->assertAppUsesReferenceDatabase();

        $findings = [];
        $unverified = [];
        $verified = 0;
        $malformedSent = 0;
        $range = $only !== false && $only !== '' ? [(int) $only] : range(1, $iterations);

        foreach ($range as $iteration) {
            $rng = new Randomizer(new Mt19937($seed * 100003 + $iteration));
            $malformed = $rng->getFloat(0.0, 1.0) < $ratio;
            $filters = $this->generateFilters($rng);
            $pairs = $this->buildPairs($filters, $rng, $malformed);
            if ($malformed) {
                $pairs = $this->mutate($pairs, $rng);
                $malformedSent++;
            }
            $query = $this->queryString($pairs);

            if ($iteration % 25 === 0) {
                fwrite(STDOUT, "  ... iteration {$iteration}\n");
            }
            $evaluation = $this->evaluate($query, $malformed ? null : $filters);
            if ($evaluation === null) {
                continue;
            }
            if ($evaluation['kind'] === 'unverified') {
                $unverified[] = sprintf('iteration %d: %s | %s', $iteration, $evaluation['note'], $this->curl($query));

                continue;
            }
            if ($evaluation['kind'] === 'verified') {
                $verified++;

                continue;
            }

            $second = $this->evaluate($query, $malformed ? null : $filters);
            if ($second !== null && $second['kind'] === $evaluation['kind'] && $second['signature'] === $evaluation['signature']) {
                $findings[] = [
                    'iteration' => $iteration,
                    'kind' => ($malformed ? 'malformed: ' : 'valid: ').$evaluation['kind'],
                    'status' => $evaluation['status'],
                    'expected' => $evaluation['expected'],
                    'actual' => $evaluation['actual'],
                    'curl' => $this->curl($query),
                ];
            } else {
                $unverified[] = sprintf('iteration %d: candidate %s did not reproduce on the second request | %s', $iteration, $evaluation['kind'], $this->curl($query));
            }
        }

        fwrite(STDOUT, sprintf(
            "\nRequests: %d iterations, %d malformed; count/rows verified against SQL: %d; reproduced findings: %d; unverified: %d\n",
            count($range),
            $malformedSent,
            $verified,
            count($findings),
            count($unverified)
        ));
        if ($findings !== []) {
            fwrite(STDOUT, "\nFINDINGS (each reproduced by a second identical request)\n");
            foreach ($findings as $f) {
                fwrite(STDOUT, sprintf(
                    "| %d | %s | HTTP %s | expected: %s | actual: %s |\n    %s\n",
                    $f['iteration'],
                    $f['kind'],
                    $f['status'],
                    $f['expected'],
                    $f['actual'],
                    $f['curl']
                ));
            }
        }
        if ($unverified !== []) {
            fwrite(STDOUT, "\nUNVERIFIED (not findings)\n");
            foreach ($unverified as $line) {
                fwrite(STDOUT, '  '.$line."\n");
            }
        }

        if ($findings !== []) {
            $this->fail(count($findings).' reproduced finding(s), see the summary above');
        }
        $this->addToAssertionCount(1);
    }

    /**
     * A search for a rare substance must list exactly the record ids the reference connection sees for it. If the
     * served app used another database, the ids would differ, so the comparison proves both use the same data.
     */
    private function assertAppUsesReferenceDatabase(): void
    {
        $filters = ['countrySearch' => [], 'matrixSearch' => [], 'sourceSearch' => [], 'categoriesSearch' => [], 'concentrationIndicatorSearch' => [], 'typeDataSourcesSearch' => [], 'dataSourceOrganisationSearch' => [], 'dataSourceLaboratorySearch' => [], 'analyticalMethodSearch' => [], 'qualityAnalyticalMethodsSearch' => [], 'fileSearch' => [], 'substances' => [self::$rareSubstances[0]], 'year_from' => null, 'year_to' => null, 'displayOption' => '1'];
        $response = self::httpGet('/empodat/search/search?'.$this->queryString([['displayOption', '1'], ['substances[]', (string) self::$rareSubstances[0]]]));
        $this->assertSame(200, $response['status'], 'Probe search failed');
        $result = $this->compareWithReference($response['body'], $filters, 200);
        $this->assertSame('verified', $result['kind'], 'The served app does not show the data of the reference database '.self::$dbDescription.': '.json_encode($result));
    }

    /**
     * @return array{countrySearch: list<int>, matrixSearch: list<int>, sourceSearch: list<int>, categoriesSearch: list<int>, concentrationIndicatorSearch: list<int>, typeDataSourcesSearch: list<int>, dataSourceOrganisationSearch: list<int>, dataSourceLaboratorySearch: list<int>, analyticalMethodSearch: list<int>, qualityAnalyticalMethodsSearch: list<int>, fileSearch: list<int>, substances: list<int>, year_from: ?int, year_to: ?int, displayOption: string}
     */
    private function generateFilters(Randomizer $rng): array
    {
        $f = [
            'countrySearch' => [], 'matrixSearch' => [], 'sourceSearch' => [], 'categoriesSearch' => [],
            'concentrationIndicatorSearch' => [], 'typeDataSourcesSearch' => [], 'dataSourceOrganisationSearch' => [],
            'dataSourceLaboratorySearch' => [], 'analyticalMethodSearch' => [], 'qualityAnalyticalMethodsSearch' => [],
            'fileSearch' => [], 'substances' => [], 'year_from' => null, 'year_to' => null,
            'displayOption' => $rng->getInt(0, 1) === 0 ? '0' : '1',
        ];

        $roll = $rng->getInt(1, 100);
        if ($roll <= 55) {
            $f['substances'] = $this->pick($rng, self::$rareSubstances, $rng->getInt(1, 3));
        } elseif ($roll <= 65) {
            $f['substances'] = $this->pick($rng, self::$commonSubstances ?: self::$rareSubstances, 1);
        } elseif ($roll <= 75) {
            $f['fileSearch'] = $this->pick($rng, self::$fileIds, $rng->getInt(1, 2));
        } elseif ($roll <= 82) {
            $f['substances'] = $this->pick($rng, self::$randomSubstances, $rng->getInt(1, 2));
        } elseif ($roll <= 90 && self::$dataSources !== []) {
            $source = self::$dataSources[$rng->getInt(0, count(self::$dataSources) - 1)];
            if ($source['organisation_id'] !== null) {
                $f['dataSourceOrganisationSearch'] = [$source['organisation_id']];
            }
            if ($source['type_data_source_id'] !== null) {
                $f['typeDataSourcesSearch'] = [$source['type_data_source_id']];
            }
            $f['year_from'] = $rng->getInt(2003, 2025);
            $f['year_to'] = $f['year_from'];
        }

        if ($f['substances'] === [] && $f['fileSearch'] === [] && $f['dataSourceOrganisationSearch'] === [] && $rng->getInt(1, 100) > 30) {
            $f['substances'] = $this->pick($rng, self::$rareSubstances, $rng->getInt(1, 2));
        }

        $optional = [
            'countrySearch' => 'countrySearch', 'matrixSearch' => 'matrixSearch', 'sourceSearch' => 'sourceSearch',
            'categoriesSearch' => 'categoriesSearch', 'concentrationIndicatorSearch' => 'concentrationIndicatorSearch',
            'typeDataSourcesSearch' => 'typeDataSourcesSearch', 'dataSourceOrganisationSearch' => 'dataSourceOrganisationSearch',
            'dataSourceLaboratorySearch' => 'dataSourceLaboratorySearch', 'analyticalMethodSearch' => 'analyticalMethodSearch',
            'qualityAnalyticalMethodsSearch' => 'qualityAnalyticalMethodsSearch',
        ];
        foreach ($optional as $field => $pool) {
            if ($f[$field] === [] && $rng->getInt(1, 100) <= 22) {
                $f[$field] = $this->pick($rng, self::$pools[$pool], $rng->getInt(1, 3));
            }
        }
        if ($f['year_from'] === null && $rng->getInt(1, 100) <= 30) {
            $f['year_from'] = $rng->getInt(1990, 2026);
        }
        if ($f['year_to'] === null && $rng->getInt(1, 100) <= 30) {
            $f['year_to'] = $rng->getInt(1990, 2026);
        }

        return $f;
    }

    /**
     * Turns the filters into query pairs the way the real browser form submits them.
     *
     * @param  array<string, mixed>  $f
     * @return list<array{0: string, 1: string}>
     */
    private function buildPairs(array $f, Randomizer $rng, bool $malformed): array
    {
        $pairs = [['displayOption', $malformed ? '1' : (string) $f['displayOption']]];
        foreach (self::MULTISELECT_FIELDS as $field) {
            $values = $f[$field];
            $style = $rng->getInt(1, 10);
            if ($style <= 7 || $values === []) {
                $pairs[] = [$field, json_encode(array_map('strval', $values), JSON_THROW_ON_ERROR)];
            } elseif ($style <= 8) {
                $pairs[] = [$field, json_encode($values, JSON_THROW_ON_ERROR)];
            } else {
                foreach ($values as $value) {
                    $pairs[] = [$field.'[]', (string) $value];
                }
            }
        }
        foreach ($f['categoriesSearch'] as $id) {
            $pairs[] = ['categoriesSearch[]', (string) $id];
        }
        $pairs[] = ['year_from', $f['year_from'] === null ? '' : (string) $f['year_from']];
        $pairs[] = ['year_to', $f['year_to'] === null ? '' : (string) $f['year_to']];
        foreach ($f['substances'] as $id) {
            $pairs[] = ['substances[]', (string) $id];
        }
        foreach ($f['fileSearch'] as $id) {
            $pairs[] = ['fileSearch[]', (string) $id];
        }
        $pairs[] = ['searchFileString', ''];

        return $pairs;
    }

    /**
     * Applies one or two malformed-input mutations to a valid request.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    private function mutate(array $pairs, Randomizer $rng): array
    {
        $jsonish = ['5', '"5"', 'null', 'true', '{"a":1}', '[[1]]', '["a"]', '[1,', '[99999999999999999999]', '[-1]', '[0]', '1,2,3', '[1.5]', '{"0":1}', "[\"1\"]\0", '[]', ''];
        $yearJunk = ['abc', '1e3', '-1', '99999999999', '1.5', '0x10', ' ', "\u{FF12}\u{FF10}\u{FF11}\u{FF10}", '2010 OR 1=1', '2010;--', str_repeat('9', 400), "20\x0010", '0', '-99999999999999999999'];
        $idJunk = ['abc', '-1', '0', '99999999999999999999', '1e3', '1.5', "5\0", 'null', ' '];
        $arrayFields = array_merge(self::MULTISELECT_FIELDS, ['fileSearch', 'categoriesSearch']);

        $count = $rng->getInt(1, 2);
        for ($i = 0; $i < $count; $i++) {
            $field = $arrayFields[$rng->getInt(0, count($arrayFields) - 1)];
            switch ($rng->getInt(1, 14)) {
                case 1:
                    $pairs = $this->without($pairs, [$field, $field.'[]']);
                    $pairs[] = [$field, $jsonish[$rng->getInt(0, count($jsonish) - 1)]];
                    break;
                case 2:
                    $pairs = $this->without($pairs, ['substances[]']);
                    $pairs[] = ['substances', ['5', 'abc', '', '1,2', '[1]', '{"a":1}'][$rng->getInt(0, 5)]];
                    break;
                case 3:
                    $pairs[] = ['substances[]', $idJunk[$rng->getInt(0, count($idJunk) - 1)]];
                    break;
                case 4:
                    $pairs[] = ['substances[0][]', '1'];
                    break;
                case 5:
                    $pairs[] = [$field.'[a][b]', '1'];
                    break;
                case 6:
                    $pairs[] = [$field.'[]', $idJunk[$rng->getInt(0, count($idJunk) - 1)]];
                    break;
                case 7:
                    $pairs = $this->without($pairs, ['year_from']);
                    $pairs[] = ['year_from', $yearJunk[$rng->getInt(0, count($yearJunk) - 1)]];
                    break;
                case 8:
                    $pairs = $this->without($pairs, ['year_to']);
                    $pairs[] = ['year_to', $yearJunk[$rng->getInt(0, count($yearJunk) - 1)]];
                    break;
                case 9:
                    $pairs[] = [['year_from', 'year_to', 'displayOption', 'id_from', 'id_to'][$rng->getInt(0, 4)].'[]', '2000'];
                    break;
                case 10:
                    $pairs = $this->without($pairs, ['displayOption']);
                    $pairs[] = ['displayOption', ['2', 'abc', '-1', '', '1e0', '0.0'][$rng->getInt(0, 5)]];
                    break;
                case 11:
                    $pairs[] = ['page', ['abc', '0', '-3', '999999', '1.5', '1e9', '', '99999999999999999999'][$rng->getInt(0, 7)]];
                    break;
                case 12:
                    $pairs[] = [['id_from', 'id_to'][$rng->getInt(0, 1)], $idJunk[$rng->getInt(0, count($idJunk) - 1)]];
                    break;
                case 13:
                    $pairs[] = ['substances[]', (string) self::$rareSubstances[0]];
                    $pairs[] = ['year_from', '2000'];
                    $pairs[] = ['year_from', '2010'];
                    break;
                default:
                    $pairs[] = [str_repeat('a[', 25).'x'.str_repeat(']', 25), '1'];
                    break;
            }
        }

        return $pairs;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  list<string>  $keys
     * @return list<array{0: string, 1: string}>
     */
    private function without(array $pairs, array $keys): array
    {
        return array_values(array_filter($pairs, static fn (array $pair): bool => ! in_array($pair[0], $keys, true)));
    }

    /**
     * @param  list<int>  $pool
     * @return list<int>
     */
    private function pick(Randomizer $rng, array $pool, int $n): array
    {
        if ($pool === []) {
            return [];
        }
        $shuffled = $rng->shuffleArray($pool);

        return array_values(array_slice($shuffled, 0, min($n, count($shuffled))));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    private function queryString(array $pairs): string
    {
        return implode('&', array_map(static fn (array $p): string => rawurlencode($p[0]).'='.rawurlencode($p[1]), $pairs));
    }

    private function curl(string $query): string
    {
        return sprintf("curl -sS -g -o /dev/null -w '%%{http_code}\\n' -H 'Host: %s' '%s/empodat/search/search?%s'", self::$host, self::$baseUrl, $query);
    }

    /**
     * Sends the request and judges it.
     *
     * @param  ?array<string, mixed>  $filters  null for malformed input (only "no 5xx" is checked)
     * @return ?array{kind: string, signature: string, status: int|string, expected: string, actual: string, note?: string}
     */
    private function evaluate(string $query, ?array $filters): ?array
    {
        $response = self::httpGet('/empodat/search/search?'.$query);
        $status = $response['status'];

        if ($status === 0) {
            return ['kind' => 'unverified', 'signature' => 'transport', 'status' => 0, 'expected' => '', 'actual' => '', 'note' => 'no response: '.($response['error'] ?? '')];
        }
        if ($status >= 500) {
            return ['kind' => 'http-5xx', 'signature' => (string) $status, 'status' => $status, 'expected' => '< 500', 'actual' => (string) $status];
        }
        if ($status === 200 && preg_match('/SQLSTATE|Stack trace|Whoops|ErrorException|Undefined (variable|array key)/', (string) preg_replace('#<script\b.*?</script>#si', '', $response['body'])) === 1) {
            return ['kind' => 'error-text-in-page', 'signature' => 'text', 'status' => $status, 'expected' => 'no error text', 'actual' => 'error text in page'];
        }
        if ($filters === null) {
            return ['kind' => 'verified', 'signature' => 'ok', 'status' => $status, 'expected' => '', 'actual' => ''];
        }

        $isResults = $status === 200 && str_contains($response['body'], '<th>Substance</th>') && str_contains($response['body'], 'table-standard');
        if (! $isResults) {
            $location = $response['location'] ?? '';

            return ['kind' => 'not-results-page', 'signature' => $status.'|'.$location, 'status' => $status, 'expected' => '200 results page', 'actual' => 'HTTP '.$status.($location !== '' ? ' -> '.$location : '')];
        }

        return $this->compareWithReference($response['body'], $filters, $status);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{kind: string, signature: string, status: int|string, expected: string, actual: string, note?: string}
     */
    private function compareWithReference(string $body, array $filters, int $status): array
    {
        $where = $this->referenceWhere($filters);
        $shownIds = [];
        if (preg_match('#<tbody>(.*?)</tbody>#s', $body, $tbody) === 1) {
            preg_match_all('#href="[^"]*/empodat/search/(\d+)"#', $tbody[1], $ids);
            $shownIds = array_map('intval', $ids[1]);
        }
        $shownCount = null;
        if ($filters['displayOption'] === '0' && preg_match('#Number of matched records:</span>\s*<span[^>]*>([^<]+)</span>#', $body, $count) === 1) {
            $shownCount = (int) preg_replace('/\D/', '', $count[1]);
        }

        try {
            self::$pdo->exec('SET statement_timeout = '.self::$refTimeoutMs);
            $capped = (int) self::$pdo->query("SELECT count(*) FROM (SELECT 1 FROM empodat_main m WHERE {$where} LIMIT ".(self::PROBE_CAP + 1).') t')->fetchColumn();
            $exact = $capped <= self::PROBE_CAP ? $capped : null;
            if ($exact === null && $shownCount !== null) {
                $exact = (int) self::$pdo->query("SELECT count(*) FROM empodat_main m WHERE {$where}")->fetchColumn();
            }
            $expectedIds = array_map('intval', self::$pdo->query("SELECT m.id FROM empodat_main m WHERE {$where} ORDER BY m.id LIMIT 200")->fetchAll(PDO::FETCH_COLUMN));
        } catch (PDOException $e) {
            return ['kind' => 'unverified', 'signature' => 'ref', 'status' => $status, 'expected' => '', 'actual' => '', 'note' => 'reference query failed: '.substr($e->getMessage(), 0, 120)];
        }

        if ($shownCount !== null && $exact !== null && $shownCount !== $exact) {
            return ['kind' => 'count-mismatch', 'signature' => (string) $shownCount, 'status' => $status, 'expected' => (string) $exact, 'actual' => (string) $shownCount];
        }
        if ($shownIds !== $expectedIds) {
            return [
                'kind' => 'rows-mismatch',
                'signature' => md5(implode(',', $shownIds)),
                'status' => $status,
                'expected' => count($expectedIds).' ids '.implode(',', array_slice($expectedIds, 0, 8)),
                'actual' => count($shownIds).' ids '.implode(',', array_slice($shownIds, 0, 8)),
            ];
        }

        return ['kind' => 'verified', 'signature' => 'ok', 'status' => $status, 'expected' => '', 'actual' => ''];
    }

    /**
     * Plain SQL for what the form means for an anonymous visitor: files that are deleted or protected are
     * hidden, every other filter must match (one-to-many joins of the scopes are expressed as EXISTS).
     *
     * @param  array<string, mixed>  $f
     */
    private function referenceWhere(array $f): string
    {
        $in = static fn (array $ids): string => implode(',', array_map('intval', $ids));
        $c = ['NOT EXISTS (SELECT 1 FROM files hf WHERE hf.id = m.file_id AND (hf.is_deleted = true OR hf.is_protected = true))'];

        if ($f['countrySearch'] !== []) {
            $c[] = 'EXISTS (SELECT 1 FROM empodat_stations st WHERE st.id = m.station_id AND st.country_id IN ('.$in($f['countrySearch']).'))';
        }
        if ($f['matrixSearch'] !== []) {
            $c[] = 'm.matrix_id IN ('.$in($f['matrixSearch']).')';
        }
        if ($f['substances'] !== []) {
            $c[] = 'm.substance_id IN ('.$in($f['substances']).')';
        }
        if ($f['concentrationIndicatorSearch'] !== []) {
            $c[] = 'm.concentration_indicator_id IN ('.$in($f['concentrationIndicatorSearch']).')';
        }
        if ($f['year_from'] !== null) {
            $c[] = 'm.sampling_date_year >= '.(int) $f['year_from'];
        }
        if ($f['year_to'] !== null) {
            $c[] = 'm.sampling_date_year <= '.(int) $f['year_to'];
        }
        if ($f['categoriesSearch'] !== []) {
            $c[] = 'EXISTS (SELECT 1 FROM susdat_substances s JOIN susdat_category_substance cs ON cs.substance_id = s.id WHERE s.id = m.substance_id AND cs.category_id IN ('.$in($f['categoriesSearch']).'))';
        }
        if ($f['sourceSearch'] !== []) {
            $c[] = 'EXISTS (SELECT 1 FROM susdat_substances s JOIN susdat_source_substance ss ON ss.substance_id = s.id WHERE s.id = m.substance_id AND ss.source_id IN ('.$in($f['sourceSearch']).'))';
        }
        if ($f['typeDataSourcesSearch'] !== [] || $f['dataSourceLaboratorySearch'] !== [] || $f['dataSourceOrganisationSearch'] !== []) {
            $d = [];
            if ($f['typeDataSourcesSearch'] !== []) {
                $d[] = 'd.type_data_source_id IN ('.$in($f['typeDataSourcesSearch']).')';
            }
            if ($f['dataSourceLaboratorySearch'] !== []) {
                $labs = $in($f['dataSourceLaboratorySearch']);
                $d[] = "(d.laboratory1_id IN ({$labs}) OR EXISTS (SELECT 1 FROM empodat_data_source_groups g WHERE g.data_source_id = d.id AND g.laboratory1_id IN ({$labs})))";
            }
            if ($f['dataSourceOrganisationSearch'] !== []) {
                $orgs = $in($f['dataSourceOrganisationSearch']);
                $d[] = "(d.organisation_id IN ({$orgs}) OR EXISTS (SELECT 1 FROM empodat_data_source_groups g WHERE g.data_source_id = d.id AND g.organisation_id IN ({$orgs})))";
            }
            $c[] = 'm.data_source_id IN (SELECT d.id FROM empodat_data_sources d WHERE '.implode(' AND ', $d).')';
        }
        if ($f['analyticalMethodSearch'] !== []) {
            $c[] = 'EXISTS (SELECT 1 FROM empodat_analytical_methods am WHERE am.id = m.method_id AND am.analytical_method_id IN ('.$in($f['analyticalMethodSearch']).'))';
        }
        if ($f['qualityAnalyticalMethodsSearch'] !== []) {
            $ranges = [];
            foreach ($f['qualityAnalyticalMethodsSearch'] as $id) {
                if (isset(self::$quality[$id])) {
                    $ranges[] = sprintf('(qm.rating >= %s AND qm.rating < %s)', self::$quality[$id]['min'], self::$quality[$id]['max']);
                }
            }
            $c[] = 'EXISTS (SELECT 1 FROM empodat_analytical_methods qm WHERE qm.id = m.method_id AND ('.($ranges === [] ? 'false' : implode(' OR ', $ranges)).'))';
        }
        if ($f['fileSearch'] !== []) {
            $c[] = 'm.file_id IN ('.$in($f['fileSearch']).')';
        }

        return implode(' AND ', $c);
    }

    /**
     * @return array{status: int, body: string, location: ?string, error: ?string}
     */
    private static function httpGet(string $path): array
    {
        $location = null;
        $ch = curl_init(self::$baseUrl.$path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => self::$timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Host: '.self::$host, 'Accept: text/html'],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$location): int {
                if (stripos($line, 'location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                return strlen($line);
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = $body === false ? curl_error($ch) : null;
        curl_close($ch);

        return ['status' => $status, 'body' => is_string($body) ? $body : '', 'location' => $location, 'error' => $error];
    }
}
