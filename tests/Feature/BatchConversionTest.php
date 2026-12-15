<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DatabaseEntity;
use App\Models\Susdat\Substance;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\TestCase;

class BatchConversionTest extends TestCase
{
    use RefreshDatabase;

    private Substance $methanol;

    protected function setUp(): void
    {
        parent::setUp();

        DatabaseEntity::factory()->public()->create(['code' => 'susdat']);

        $this->methanol = Substance::factory()->create([
            'code' => '00070123',
            'name' => 'Methanol',
            'cas_number' => '67-56-1',
            'stdinchikey' => 'OKKJLVBELUTLKV-UHFFFAOYSA-N',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function convertedResults(array $payload): array
    {
        $response = $this->post(route('susdat.batch.convert'), $payload);
        $response->assertOk();

        return $response->viewData('results');
    }

    /**
     * Converts and counts the queries that read susdat_substances during the request.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function convertedResultsWithQueryCount(array $payload): array
    {
        $substanceQueries = 0;
        $counting = true;

        DB::listen(function (QueryExecuted $query) use (&$substanceQueries, &$counting): void {
            if ($counting && str_contains($query->sql, 'susdat_substances')) {
                $substanceQueries++;
            }
        });

        $results = $this->convertedResults($payload);
        $counting = false;

        return [$results, $substanceQueries];
    }

    /**
     * Asserts every listed input is a plain "not found" row (not a "not searched" row).
     *
     * @param  array<int, array<string, mixed>>  $results
     * @param  array<int, string>  $inputs
     */
    private function assertNotFound(array $results, array $inputs): void
    {
        foreach ($inputs as $input) {
            $row = collect($results)->firstWhere('input', $input);

            $this->assertNotNull($row, "No result row for input [{$input}]");
            $this->assertFalse($row['found'], "Input [{$input}] must not be found");
            $this->assertNull($row['susdat_id'], "Input [{$input}] must have no SUSDAT ID");
            $this->assertNull($row['note'], "Input [{$input}] must be not found, not skipped");
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     */
    private function assertFindsMethanol(array $results, string $input): void
    {
        $row = collect($results)->firstWhere('input', $input);

        $this->assertNotNull($row, "No result row for input [{$input}]");
        $this->assertTrue($row['found'], "Input [{$input}] must be found");
        $this->assertSame($this->methanol->code, $row['susdat_id']);
    }

    public function test_batch_form_opens_and_posts_to_convert_route(): void
    {
        $response = $this->get(route('susdat.batch.index'));

        $response->assertOk();
        $response->assertSee(route('susdat.batch.convert'), false);
        foreach (['cas_no', 'substance_name', 'std_inchikey', 'susdat_id'] as $type) {
            $response->assertSee('value="'.$type.'"', false);
        }
    }

    public function test_susdat_id_with_ns_prefix_finds_substance_and_reports_unknown_id(): void
    {
        $this->assertNotSame((string) $this->methanol->id, $this->methanol->code);

        $response = $this->post(route('susdat.batch.convert'), [
            'identifiers' => "NS70123\nNS99999",
            'input_type' => 'susdat_id',
            'exact_match' => '1',
        ]);

        $response->assertOk();
        $response->assertSee('Methanol');
        $response->assertSee('NS00070123');

        $results = $response->viewData('results');
        $this->assertCount(2, $results);

        $found = collect($results)->firstWhere('input', 'NS70123');
        $this->assertTrue($found['found']);
        $this->assertSame('00070123', $found['susdat_id']);
        $this->assertSame('Methanol', $found['substance_name']);

        $missing = collect($results)->firstWhere('input', 'NS99999');
        $this->assertFalse($missing['found']);
        $this->assertNull($missing['susdat_id']);
        $this->assertNull($missing['substance_name']);
    }

    public function test_susdat_id_is_matched_on_code_not_on_internal_id(): void
    {
        $results = $this->convertedResults([
            'identifiers' => 'NS'.$this->methanol->id,
            'input_type' => 'susdat_id',
            'exact_match' => '1',
        ]);

        $this->assertCount(1, $results);
        $this->assertFalse($results[0]['found']);
    }

    public function test_cas_exact_match_finds_substance_and_other_cas_does_not(): void
    {
        $results = $this->convertedResults([
            'identifiers' => "67-56-1\n64-17-5",
            'input_type' => 'cas_no',
            'exact_match' => '1',
        ]);

        $found = collect($results)->firstWhere('input', '67-56-1');
        $this->assertTrue($found['found']);
        $this->assertSame('Methanol', $found['substance_name']);
        $this->assertSame('67-56-1', $found['cas_no']);
        $this->assertSame('00070123', $found['susdat_id']);

        $other = collect($results)->firstWhere('input', '64-17-5');
        $this->assertFalse($other['found']);
        $this->assertCount(2, $results);
    }

    public function test_substance_name_partial_match_works_only_without_exact_match(): void
    {
        $partial = $this->convertedResults([
            'identifiers' => 'ethan',
            'input_type' => 'substance_name',
        ]);

        $this->assertCount(1, $partial);
        $this->assertTrue($partial[0]['found']);
        $this->assertSame('Methanol', $partial[0]['substance_name']);

        $exact = $this->convertedResults([
            'identifiers' => 'ethan',
            'input_type' => 'substance_name',
            'exact_match' => '1',
        ]);

        $this->assertCount(1, $exact);
        $this->assertFalse($exact[0]['found']);

        $exactFull = $this->convertedResults([
            'identifiers' => 'methanol',
            'input_type' => 'substance_name',
            'exact_match' => '1',
        ]);

        $this->assertTrue($exactFull[0]['found']);
    }

    public function test_std_inchikey_finds_substance(): void
    {
        $results = $this->convertedResults([
            'identifiers' => 'OKKJLVBELUTLKV-UHFFFAOYSA-N',
            'input_type' => 'std_inchikey',
            'exact_match' => '1',
        ]);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['found']);
        $this->assertSame('Methanol', $results[0]['substance_name']);
        $this->assertSame('OKKJLVBELUTLKV-UHFFFAOYSA-N', $results[0]['std_inchikey']);
        $this->assertSame('00070123', $results[0]['susdat_id']);
    }

    public function test_multi_line_input_returns_all_matching_substances(): void
    {
        $ethanol = Substance::factory()->create([
            'code' => '00070456',
            'name' => 'Ethanol',
            'cas_number' => '64-17-5',
            'stdinchikey' => 'LFQSCWFLJHTTHZ-UHFFFAOYSA-N',
        ]);

        $results = $this->convertedResults([
            'identifiers' => "67-56-1\r\n\r\n64-17-5\n50-00-0\n",
            'input_type' => 'cas_no',
            'exact_match' => '1',
        ]);

        $this->assertCount(3, $results);
        $foundCodes = collect($results)->where('found', true)->pluck('susdat_id')->sort()->values()->all();
        $this->assertSame([$this->methanol->code, $ethanol->code], $foundCodes);
        $this->assertFalse(collect($results)->firstWhere('input', '50-00-0')['found']);
    }

    public function test_invalid_input_is_refused_with_validation_errors(): void
    {
        $this->post(route('susdat.batch.convert'), [
            'identifiers' => '',
            'input_type' => 'cas_no',
        ])->assertSessionHasErrors('identifiers');

        $this->post(route('susdat.batch.convert'), [
            'identifiers' => '67-56-1',
        ])->assertSessionHasErrors('input_type');

        $this->post(route('susdat.batch.convert'), [
            'identifiers' => '67-56-1',
            'input_type' => 'smiles',
        ])->assertSessionHasErrors('input_type');

        $this->post(route('susdat.batch.convert'), [
            'identifiers' => str_repeat('a', 10001),
            'input_type' => 'cas_no',
        ])->assertSessionHasErrors('identifiers');
    }

    public function test_wrong_cas_numbers_are_not_found_and_malformed_ones_never_reach_the_database(): void
    {
        $malformedExact = ['67561', 'CAS 67-56-1', '6-56-1', '67-56-1-1', '1234567890-12-3', "';--", '<script>alert(1)</script>', '𠺗𠺗'];

        [$exact, $exactQueries] = $this->convertedResultsWithQueryCount([
            'identifiers' => implode("\n", ['67-56-2', ...$malformedExact]),
            'input_type' => 'cas_no',
            'exact_match' => '1',
        ]);

        $this->assertCount(9, $exact);
        $this->assertNotFound($exact, ['67-56-2', ...$malformedExact]);
        $this->assertSame(1, $exactQueries, 'Exact mode runs one combined query, only for the well-formed CAS');

        $malformedPartial = ['abc', '12', '67-56-1;', '67-56-1x', '1234567890123', '𠺗'];

        [$partial, $partialQueries] = $this->convertedResultsWithQueryCount([
            'identifiers' => implode("\n", ['56-1', '99-99-9', ...$malformedPartial]),
            'input_type' => 'cas_no',
        ]);

        $this->assertCount(8, $partial);
        $this->assertFindsMethanol($partial, '56-1');
        $this->assertNotFound($partial, ['99-99-9', ...$malformedPartial]);
        $this->assertSame(2, $partialQueries, 'Partial mode queries only the 2 well-formed lines');
    }

    public function test_wrong_inchikeys_are_not_found_and_malformed_ones_never_reach_the_database(): void
    {
        $malformedExact = [
            'OKKJLVBELUTLKV',
            'OKKJLVBELUTLKV-UHFFFAOYSA',
            'OKKJLVBELUTLKV1UHFFFAOYSA-N',
            'OKKJLVBELUTLKV-UHFFFAOYSA-NN',
            "';--",
            '<script>alert(1)</script>',
            '𠺗',
        ];

        [$exact, $exactQueries] = $this->convertedResultsWithQueryCount([
            'identifiers' => implode("\n", ['okkjlvbelutlkv-uhfffaoysa-n', 'OKKJLVBELUTLKV-UHFFFAOYSA-X', ...$malformedExact]),
            'input_type' => 'std_inchikey',
            'exact_match' => '1',
        ]);

        $this->assertCount(9, $exact);
        $this->assertFindsMethanol($exact, 'okkjlvbelutlkv-uhfffaoysa-n');
        $this->assertNotFound($exact, ['OKKJLVBELUTLKV-UHFFFAOYSA-X', ...$malformedExact]);
        $this->assertSame(1, $exactQueries, 'Exact mode runs one combined query, only for the well-formed keys');

        $malformedPartial = ['OK', 'OKKJ1', '𠺗𠺗𠺗', "OKKJ';--"];

        [$partial, $partialQueries] = $this->convertedResultsWithQueryCount([
            'identifiers' => implode("\n", ['OKKJLVBELUTLKV', 'ZZZZZZZZ', ...$malformedPartial]),
            'input_type' => 'std_inchikey',
        ]);

        $this->assertCount(6, $partial);
        $this->assertFindsMethanol($partial, 'OKKJLVBELUTLKV');
        $this->assertNotFound($partial, ['ZZZZZZZZ', ...$malformedPartial]);
        $this->assertSame(2, $partialQueries, 'Partial mode queries only the 2 well-formed lines');
    }

    public function test_wrong_norman_ids_are_not_found_and_susid_is_always_an_exact_lookup(): void
    {
        $valid = ['NS00070123', 'ns70123', '70123'];
        $wellFormedAbsent = ['NS99999999', 'NS7012'];
        $malformed = ['NS123456789', 'NSX70123', 'N70123', 'NS-70123', '70123.5', "NS70123';--", '𠺗'];

        foreach ([['exact_match' => '1'], []] as $mode) {
            [$results, $queries] = $this->convertedResultsWithQueryCount([
                'identifiers' => implode("\n", [...$valid, ...$wellFormedAbsent, ...$malformed]),
                'input_type' => 'susdat_id',
                ...$mode,
            ]);

            $this->assertCount(12, $results);
            foreach ($valid as $input) {
                $this->assertFindsMethanol($results, $input);
            }
            $this->assertNotFound($results, [...$wellFormedAbsent, ...$malformed]);
            $this->assertSame(1, $queries, 'SUSID runs one combined exact query, also without the exact-match checkbox');
        }
    }

    public function test_csv_download_contains_header_and_found_row_only(): void
    {
        $this->post(route('susdat.batch.convert'), [
            'identifiers' => "67-56-1\n64-17-5",
            'input_type' => 'cas_no',
            'exact_match' => '1',
        ])->assertOk();

        $response = $this->actingAs(User::factory()->create())->get(route('susdat.batch.download.csv'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.csv', (string) $response->headers->get('Content-Disposition'));

        $lines = array_values(array_filter(
            array_map('str_getcsv', preg_split('/\r?\n/', $response->streamedContent())),
            fn (array $row): bool => $row !== [null],
        ));

        $this->assertCount(2, $lines);
        $this->assertSame(
            ['Input Identifier', 'SUSDAT ID', 'Substance Name', 'CAS No.', 'StdInChIKey'],
            $lines[0],
        );
        $this->assertSame(
            ['67-56-1', 'NS00070123', 'Methanol', '67-56-1', 'OKKJLVBELUTLKV-UHFFFAOYSA-N'],
            $lines[1],
        );
    }

    public function test_xlsx_download_is_a_real_workbook_with_the_found_row(): void
    {
        $this->post(route('susdat.batch.convert'), [
            'identifiers' => "67-56-1\n64-17-5",
            'input_type' => 'cas_no',
            'exact_match' => '1',
        ])->assertOk();

        $response = $this->actingAs(User::factory()->create())->get(route('susdat.batch.download.xlsx'));

        $response->assertOk();
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('.xlsx', $disposition);

        $source = $response->baseResponse->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'batch_').'.xlsx';
        copy($source, $copy);

        try {
            $this->assertSame('PK', substr((string) file_get_contents($copy), 0, 2));

            $rows = SimpleExcelReader::create($copy)->getRows()->toArray();

            $this->assertCount(1, $rows);
            $this->assertSame('67-56-1', (string) $rows[0]['Input Identifier']);
            $this->assertSame('NS00070123', $rows[0]['SUSDAT ID']);
            $this->assertSame('Methanol', $rows[0]['Substance Name']);
            $this->assertSame('67-56-1', $rows[0]['CAS No.']);
            $this->assertSame('OKKJLVBELUTLKV-UHFFFAOYSA-N', $rows[0]['StdInChIKey']);
        } finally {
            @unlink($copy);
        }
    }

    public function test_guest_downloads_redirect_to_login(): void
    {
        $this->post(route('susdat.batch.convert'), [
            'identifiers' => '67-56-1',
            'input_type' => 'cas_no',
            'exact_match' => '1',
        ])->assertOk();

        $this->get(route('susdat.batch.download.csv'))->assertRedirect(route('login'));
        $this->get(route('susdat.batch.download.xlsx'))->assertRedirect(route('login'));
    }

    public function test_downloads_without_prior_conversion_redirect_back_with_error(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('susdat.batch.download.csv'))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->get(route('susdat.batch.download.xlsx'))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_private_susdat_module_returns_403_for_guest(): void
    {
        DatabaseEntity::where('code', 'susdat')->update(['is_public' => false]);

        $this->get(route('susdat.batch.index'))->assertForbidden();
    }
}
