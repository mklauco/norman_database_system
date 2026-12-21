<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use Spatie\SimpleExcel\SimpleExcelReader;

class ProjectPublicationsAndLinksSeeder extends Seeder
{
    /**
     * Fill project_publications and project_links from the unchanged NDS1 export of dct_list_project.
     *
     * Projects are matched by exact name, never by id. Runs only when both tables are empty.
     */
    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $this->command->info('Starting project publications and links seeding...');

        if (DB::table('project_publications')->exists() || DB::table('project_links')->exists()) {
            $this->command->error('project_publications or project_links already contains rows. Nothing was changed.');

            return;
        }

        $csvPath = base_path('database/seeders/seeds/dct_list_project_nds1_2026_12_21.csv');

        if (! file_exists($csvPath)) {
            $this->command->error("CSV file not found at: {$csvPath}");

            return;
        }

        $reader = SimpleExcelReader::create($csvPath)
            ->useDelimiter(',')
            ->headersToSnakeCase(false);

        $now = now();
        $publicationRecords = [];
        $linkRecords = [];
        $summary = [];
        $skipped = [];
        $warnings = [];

        foreach ($reader->getRows() as $row) {
            $nds1Id = (string) ($row['list_project_id'] ?? '');
            $title = trim((string) ($row['list_project_title'] ?? ''));

            $projectIds = DB::table('projects')->where('name', $title)->pluck('id');

            if ($projectIds->count() !== 1) {
                $skipped[] = [
                    $nds1Id,
                    $title,
                    $projectIds->isEmpty() ? 'no project with this name' : 'more than one project with this name',
                ];

                continue;
            }

            $projectId = (int) $projectIds->first();
            $publications = self::parsePublications((string) ($row['list_project_publications'] ?? ''));
            $links = self::parseLinks((string) ($row['list_project_links'] ?? ''), $rowWarnings);

            foreach ($rowWarnings as [$href, $text]) {
                $warnings[] = [$nds1Id, $title, $href, $text];
            }

            foreach ($publications as $publication) {
                $publicationRecords[] = [
                    'project_id' => $projectId,
                    'publication' => $publication,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach ($links as $link) {
                $linkRecords[] = [
                    'project_id' => $projectId,
                    'link' => $link,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $summary[] = [$nds1Id, $title, (string) $projectId, (string) count($publications), (string) count($links)];
        }

        DB::transaction(function () use ($publicationRecords, $linkRecords): void {
            foreach ($publicationRecords as $record) {
                DB::table('project_publications')->insert($record);
            }

            foreach ($linkRecords as $record) {
                DB::table('project_links')->insert($record);
            }
        });

        $this->command->table(
            ['NDS1 id', 'Title', 'NDS 2.0 project id', 'Publications', 'Links'],
            $summary
        );

        if ($warnings !== []) {
            $this->command->warn('Links whose visible text differs from the stored href:');
            $this->command->table(['NDS1 id', 'Title', 'Stored (href)', 'Visible text'], $warnings);
        }

        if ($skipped !== []) {
            $this->command->error('Skipped rows:');
            $this->command->table(['NDS1 id', 'Title', 'Reason'], $skipped);
        }

        $this->command->info(sprintf(
            'Done. Projects filled: %d, skipped: %d, publications inserted: %d, links inserted: %d.',
            count($summary),
            count($skipped),
            count($publicationRecords),
            count($linkRecords)
        ));
    }

    /**
     * Split an NDS1 field into raw items: the contents of each <li>, or the whole value when it has no <li>.
     *
     * @return list<string>
     */
    public static function splitItems(string $value): array
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        if (trim($value) === '') {
            return [];
        }

        if (stripos($value, '<li') !== false) {
            preg_match_all('/<li\b[^>]*>(.*?)<\/li\s*>/is', $value, $matches);

            return $matches[1];
        }

        return [$value];
    }

    /**
     * Reduce an HTML fragment to plain text with single spaces.
     */
    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @return list<string>
     */
    public static function parsePublications(string $value): array
    {
        $items = [];

        foreach (self::splitItems($value) as $item) {
            $text = self::plainText($item);

            if ($text !== '') {
                $items[] = $text;
            }
        }

        return $items;
    }

    /**
     * Links use the anchor href when present, otherwise the plain text of the item.
     *
     * @param  list<array{0: string, 1: string}>|null  $warnings  Filled with [href, visible text] where they differ.
     * @return list<string>
     */
    public static function parseLinks(string $value, ?array &$warnings = null): array
    {
        $warnings = [];
        $items = [];

        foreach (self::splitItems($value) as $item) {
            if (preg_match('/<a\b[^>]*?\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')[^>]*>(.*?)<\/a\s*>/is', $item, $m) === 1) {
                $href = trim(html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $text = self::plainText($m[3]);

                if ($href !== '') {
                    if ($text !== $href) {
                        $warnings[] = [$href, $text];
                    }
                    $items[] = $href;

                    continue;
                }
            }

            $text = self::plainText($item);

            if ($text !== '') {
                $items[] = $text;
            }
        }

        return $items;
    }
}

// To run this seeder:
// php artisan db:seed --class=ProjectPublicationsAndLinksSeeder
