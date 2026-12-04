<?php

declare(strict_types=1);

namespace Tests\Feature\Empodat;

use App\Livewire\Empodat\FileSearchTest;
use App\Models\Backend\File;
use App\Models\DatabaseEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FileSearchIdRangesTest extends TestCase
{
    use RefreshDatabase;

    private function empodatEntity(): DatabaseEntity
    {
        return DatabaseEntity::query()->where('code', 'empodat')->first()
            ?? DatabaseEntity::factory()->create([
                'id' => File::EMPODAT_DATABASE_ENTITY_ID,
                'code' => 'empodat',
            ]);
    }

    private function makeFile(string $name, int $from, int $to): File
    {
        return File::query()->create([
            'name' => $name,
            'original_name' => $name,
            'database_entity_id' => $this->empodatEntity()->id,
            'main_id_from' => $from,
            'main_id_to' => $to,
        ]);
    }

    /**
     * @return array<int, File>
     */
    private function makeFiles(int $count): array
    {
        $files = [];

        for ($i = 1; $i <= $count; $i++) {
            $files[] = $this->makeFile("pick_file_{$i}.csv", $i * 1000, $i * 1000 + 99);
        }

        return $files;
    }

    /**
     * @param  array<int, File>  $files
     */
    private function assertFilesSelected($component, array $files): void
    {
        $component->assertSet('selectedFiles', fn (array $selected): bool => collect($selected)->pluck('id')->sort()->values()->all()
            === collect($files)->pluck('id')->sort()->values()->all());

        foreach ($files as $file) {
            $component->assertSeeHtml('<input type="hidden" name="fileSearch[]" value="'.$file->id.'">');
        }
    }

    public function test_two_ticked_files_are_selected_and_submitted_with_the_form(): void
    {
        $files = $this->makeFiles(2);

        $component = Livewire::test(FileSearchTest::class)
            ->set('search', 'pick_file')
            ->set('selectedFileIds', [$files[0]->id, $files[1]->id])
            ->call('applyFileFilter');

        $this->assertFilesSelected($component, $files);
    }

    public function test_three_ticked_files_are_selected_and_submitted_with_the_form(): void
    {
        $files = $this->makeFiles(3);

        $component = Livewire::test(FileSearchTest::class)
            ->set('search', 'pick_file')
            ->set('selectedFileIds', array_map(fn (File $file): int => $file->id, $files))
            ->call('applyFileFilter');

        $this->assertFilesSelected($component, $files);
    }

    public function test_select_all_displayed_selects_every_file_in_the_result_list(): void
    {
        $files = $this->makeFiles(3);

        $component = Livewire::test(FileSearchTest::class)
            ->set('search', 'pick_file')
            ->call('selectAllDisplayed');

        $this->assertFilesSelected($component, $files);
    }

    public function test_remove_file_keeps_the_others_and_clear_filters_removes_all(): void
    {
        $files = $this->makeFiles(3);

        $component = Livewire::test(FileSearchTest::class, ['existingFiles' => array_map(fn (File $file): int => $file->id, $files)])
            ->call('removeFile', $files[0]->id);

        $this->assertFilesSelected($component, [$files[1], $files[2]]);
        $component->assertDontSeeHtml('<input type="hidden" name="fileSearch[]" value="'.$files[0]->id.'">');

        $component->call('clearFilters')
            ->assertSet('selectedFileIds', [])
            ->assertSet('selectedFiles', [])
            ->assertDontSeeHtml('name="fileSearch[]"');
    }

    public function test_selected_files_show_their_id_ranges_and_combined_legacy_string(): void
    {
        $later = $this->makeFile('range_later.csv', 163220615, 163220887);
        $earlier = $this->makeFile('range_earlier.csv', 159109497, 159109520);

        Livewire::test(FileSearchTest::class, ['existingFiles' => [$later->id, $earlier->id]])
            ->assertSee('IDs 159109497 – 159109520', false)
            ->assertSee('IDs 163220615 – 163220887', false)
            ->assertSee('ID from 159109497 to 159109520 & 163220615 to 163220887')
            ->assertSeeHtml('name="fileSearch[]"');
    }

    public function test_no_range_line_without_selected_files(): void
    {
        Livewire::test(FileSearchTest::class)
            ->assertDontSee('ID from')
            ->assertDontSeeHtml('data-testid="id-ranges"');
    }
}
