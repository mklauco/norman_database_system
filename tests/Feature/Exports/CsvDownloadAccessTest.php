<?php

declare(strict_types=1);

namespace Tests\Feature\Exports;

use App\Models\Backend\ExportDownload;
use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Every module's CSV download link: login required, only the creator of the export or an admin gets the file.
 */
class CsvDownloadAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function modules(): array
    {
        return [
            'susdat' => ['susdat', 'susdat', 'susdat.csv.download', 'exports/susdat'],
            'empodat' => ['empodat', 'empodat', 'csv.download', 'exports/empodat'],
            'arbg bacteria' => ['arbg', 'arbg.bacteria', 'arbg.bacteria.csv.download', 'exports/arbg/bacteria'],
            'arbg gene' => ['arbg', 'arbg.gene', 'arbg.gene.csv.download', 'exports/arbg/gene'],
            'indoor' => ['indoor', 'indoor', 'indoor.csv.download', 'exports/indoor'],
            'passive' => ['passive', 'passive', 'passive.csv.download', 'exports/passive'],
            'bioassay' => ['bioassay', 'bioassay', 'bioassay.csv.download', 'exports/bioassay'],
            'sars' => ['sars', 'sars', 'sars.csv.download', 'exports/sars'],
            'literature' => ['literature', 'literature', 'literature.csv.download', 'exports/literature'],
            'empodat suspect' => ['empodat_suspect', 'empodat_suspect', 'empodat_suspect.csv.download', 'exports/empodat_suspect'],
        ];
    }

    #[DataProvider('modules')]
    public function test_guest_is_redirected_to_login(string $moduleCode, string $databaseKey, string $route, string $directory): void
    {
        [, $filename] = $this->exportOf($moduleCode, $databaseKey, $directory);

        $this->get(route($route, $filename))->assertRedirect(route('login'));
    }

    #[DataProvider('modules')]
    public function test_other_user_gets_404(string $moduleCode, string $databaseKey, string $route, string $directory): void
    {
        [, $filename] = $this->exportOf($moduleCode, $databaseKey, $directory);

        $this->actingAs(User::factory()->create())->get(route($route, $filename))->assertNotFound();
    }

    #[DataProvider('modules')]
    public function test_owner_downloads_the_file(string $moduleCode, string $databaseKey, string $route, string $directory): void
    {
        [$owner, $filename] = $this->exportOf($moduleCode, $databaseKey, $directory);

        $this->actingAs($owner)->get(route($route, $filename))->assertOk()->assertDownload($filename);
    }

    #[DataProvider('modules')]
    public function test_admin_downloads_the_file(string $moduleCode, string $databaseKey, string $route, string $directory): void
    {
        [, $filename] = $this->exportOf($moduleCode, $databaseKey, $directory);

        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $this->actingAs($admin)->get(route($route, $filename))->assertOk()->assertDownload($filename);
    }

    /**
     * Opens the module, creates user A's export record and stores its file.
     *
     * @return array{0: User, 1: string}
     */
    private function exportOf(string $moduleCode, string $databaseKey, string $directory): array
    {
        DatabaseEntity::factory()->public()->create(['code' => $moduleCode]);

        $owner = User::factory()->create();
        $filename = $databaseKey.'_export_uid_'.$owner->id.'_20260101120000.csv';

        ExportDownload::create([
            'user_id' => $owner->id,
            'filename' => $filename,
            'format' => 'csv',
            'database_key' => $databaseKey,
            'status' => 'completed',
        ]);

        Storage::disk('local')->put($directory.'/'.$filename, "id\n1\n");

        return [$owner, $filename];
    }
}
