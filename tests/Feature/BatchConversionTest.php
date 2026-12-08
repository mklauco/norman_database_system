<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DatabaseEntity;
use App\Models\Susdat\Substance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'code' => '70123',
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
        $response->assertSee('NS70123');

        $results = $response->viewData('results');
        $this->assertCount(2, $results);

        $found = collect($results)->firstWhere('input', 'NS70123');
        $this->assertTrue($found['found']);
        $this->assertSame('70123', $found['susdat_id']);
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
        $this->assertSame('70123', $found['susdat_id']);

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
        $this->assertSame('70123', $results[0]['susdat_id']);
    }

    public function test_multi_line_input_returns_all_matching_substances(): void
    {
        $ethanol = Substance::factory()->create([
            'code' => '70456',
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
            ['67-56-1', 'NS70123', 'Methanol', '67-56-1', 'OKKJLVBELUTLKV-UHFFFAOYSA-N'],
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
            $this->assertSame('NS70123', $rows[0]['SUSDAT ID']);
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
