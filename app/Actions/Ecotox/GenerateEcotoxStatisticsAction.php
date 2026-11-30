<?php

declare(strict_types=1);

namespace App\Actions\Ecotox;

use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\LowestPNECMain;
use App\Models\Statistic;
use RuntimeException;

/**
 * Computes the four numbers shown on the legacy Ecotox home page
 * (nds/ecotox/index.php) and stores them in one statistics row
 * (key "ecotox.totals").
 *
 * Legacy queries:
 * - substances with lowest PNEC: COUNT(DISTINCT sus_id) FROM lowestpnec WHERE lowest_active = 1
 * - substances with verified lowest PNEC: the same plus lowest_sum_vote > 1
 * - experimental endpoint values: COUNT(*) of the experimental data table
 * - substances with experimental data: COUNT(DISTINCT sus_id) of the experimental data table
 */
class GenerateEcotoxStatisticsAction
{
    public const STATISTIC_KEY = 'ecotox.totals';

    /**
     * @return array{substances_with_lowest_pnec: int, substances_with_verified_lowest_pnec: int, experimental_endpoint_values: int, substances_with_experimental_data: int}
     */
    public function handle(): array
    {
        $entity = DatabaseEntity::query()->where('code', 'ecotox')->first();

        if ($entity === null) {
            throw new RuntimeException('database_entities row "ecotox" is missing; Ecotox statistics not stored.');
        }

        $totals = [
            'substances_with_lowest_pnec' => LowestPNECMain::query()
                ->where('lowest_active', 1)
                ->distinct()
                ->count('sus_id'),
            'substances_with_verified_lowest_pnec' => LowestPNECMain::query()
                ->where('lowest_active', 1)
                ->where('lowest_sum_vote', '>', 1)
                ->distinct()
                ->count('sus_id'),
            'experimental_endpoint_values' => EcotoxFinal::count(),
            'substances_with_experimental_data' => EcotoxFinal::query()
                ->distinct()
                ->count('sus_id'),
        ];

        Statistic::query()->updateOrCreate(
            ['database_entity_id' => $entity->id, 'key' => self::STATISTIC_KEY],
            ['meta_data' => $totals + ['generated_at' => now()->toIso8601String()]],
        );

        return $totals;
    }
}
