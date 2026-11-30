<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use Illuminate\Support\Facades\DB;

/**
 * Koc and BCF of a substance (legacy getKocBCF(), ajaxLowestPnec.php:7-21): the experimental value when it is not 0,
 * else the predicted one; 0 and a missing value both count as "no value" (null).
 */
final class KocBcfReader
{
    /**
     * @return array{0: float|null, 1: float|null} Koc, BCF
     */
    public static function forSubstanceId(int $substanceId): array
    {
        $row = DB::table('susdat_usepa')->where('substance_id', $substanceId)->first();
        if ($row === null) {
            return [null, null];
        }

        $koc = $row->usepa_Koc_min_experimental ?: $row->usepa_Koc_min_predicted;
        $bcf = $row->usepa_BCF_experimental ?: $row->usepa_BCF_predicted;

        return [$koc ? (float) $koc : null, $bcf ? (float) $bcf : null];
    }
}
