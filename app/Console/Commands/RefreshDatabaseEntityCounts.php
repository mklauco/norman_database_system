<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ecotox\GenerateEcotoxStatisticsAction;
use App\Actions\RefreshDatabaseEntityCountsAction;
use App\Models\DatabaseEntity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RefreshDatabaseEntityCounts extends Command
{
    /**
     * @var string
     */
    protected $signature = 'database-entities:refresh-counts
                            {--code=* : Only refresh these module codes}';

    /**
     * @var string
     */
    protected $description = 'Recompute number_of_records and last_update of the database modules (EMPODAT and EMPODAT Suspect excluded) and regenerate the Ecotox home page statistics';

    public function handle(RefreshDatabaseEntityCountsAction $action, GenerateEcotoxStatisticsAction $statistics): int
    {
        /** @var array<int, string> $codes */
        $codes = $this->option('code');
        $codes = $codes === [] ? null : $codes;

        $old = DatabaseEntity::query()->pluck('number_of_records', 'code');
        $results = $action->handle($codes);

        $rows = [];
        foreach ($results as $code => $count) {
            $rows[] = [$code, $old[$code] ?? '-', $count];
        }

        $this->table(['code', 'old', 'new'], $rows);

        $requested = $codes ?? $action->codes();
        $missing = array_diff($requested, array_keys($results));

        if ($missing !== []) {
            $this->warn('Not refreshed: '.implode(', ', $missing));
        }

        if ($codes === null || in_array('ecotox', $codes, true)) {
            try {
                $totals = $statistics->handle();

                $statisticRows = [];
                foreach ($totals as $statistic => $value) {
                    $statisticRows[] = [$statistic, $value];
                }

                $this->table(['statistic', 'value'], $statisticRows);
            } catch (Throwable $exception) {
                Log::error('Generating Ecotox statistics failed', ['message' => $exception->getMessage()]);
                $this->warn('Ecotox statistics not generated: '.$exception->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
