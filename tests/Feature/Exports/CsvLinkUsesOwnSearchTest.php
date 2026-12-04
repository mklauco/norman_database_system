<?php

declare(strict_types=1);

namespace Tests\Feature\Exports;

use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The Download CSV link of a result page points to the search the user is looking at,
 * also on page 2 and also when somebody else has searched in the meantime.
 */
class CsvLinkUsesOwnSearchTest extends TestCase
{
    use RefreshDatabase;

    private const ROWS = 201;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function moduleProvider(): array
    {
        return [
            'sars' => ['sars', 'sars.search.search', ['displayOption' => 0, 'countrySearch' => ['Germany']]],
            'literature' => ['literature', 'literature.search.search', ['displayOption' => 0, 'countrySearch' => [1]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('moduleProvider')]
    public function test_csv_link_on_page_two_carries_the_own_search_log_id(string $databaseKey, string $searchRoute, array $parameters): void
    {
        $this->seedRecords($databaseKey);

        $user = User::factory()->create();
        $other = User::factory()->create();

        $page1 = $this->actingAs($user)->get(route($searchRoute, $parameters));
        $page1->assertOk();

        $ownLogId = (int) QueryLog::query()->where('user_id', $user->id)->value('id');
        $this->assertGreaterThan(0, $ownLogId);
        $this->assertSame($ownLogId, $this->downloadLogId((string) $page1->getContent()));

        $foreignLogId = QueryLog::query()->insertGetId([
            'content' => json_encode(['request' => [], 'bindings' => []]),
            'query' => 'select 1',
            'user_id' => $other->id,
            'total_count' => self::ROWS,
            'actual_count' => self::ROWS,
            'database_key' => $databaseKey,
            'query_hash' => hash('sha256', 'select 1'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertGreaterThan($ownLogId, $foreignLogId);

        $this->assertSame(1, preg_match('#href="([^"]*[?&;]page=2[^"]*)"#', (string) $page1->getContent(), $next));
        $page2Url = html_entity_decode($next[1]);
        $this->assertStringContainsString('query_log_id='.$ownLogId, $page2Url);

        $page2 = $this->actingAs($user)->get($page2Url);
        $page2->assertOk();
        $this->assertSame($ownLogId, $this->downloadLogId((string) $page2->getContent()));

        $forged = $this->actingAs($user)->get(route($searchRoute, $parameters + ['page' => 2, 'query_log_id' => $foreignLogId]));
        $forged->assertOk();
        $this->assertNull($this->downloadLogId((string) $forged->getContent()));
    }

    private function downloadLogId(string $html): ?int
    {
        return preg_match('#/search/downloadjob/(\d+)#', $html, $matches) === 1 ? (int) $matches[1] : null;
    }

    private function seedRecords(string $databaseKey): void
    {
        DatabaseEntity::factory()->public()->create(['code' => $databaseKey, 'number_of_records' => self::ROWS]);

        if ($databaseKey === 'literature') {
            DB::table('list_countries')->insert(['id' => 1, 'code' => 'DE', 'name' => 'Germany']);
        }

        $rows = [];
        for ($id = 1; $id <= self::ROWS; $id++) {
            $rows[] = $databaseKey === 'literature'
                ? ['id' => $id, 'country_id' => 1]
                : ['id' => $id, 'name_of_country' => 'Germany'];
        }

        DB::table($databaseKey === 'literature' ? 'literature_temp_main' : 'sars_cov_main')->insert($rows);
    }
}
