<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

/**
 * The four blocks of the legacy PNEC derivation page (legacy $typeID 1-4).
 *
 * Legacy sources: getPnecDerivationType() (inc/functions.php:684) for the records of a block,
 * getEcotoxDataType() (inc/functions.php:661) for the derivations of a block, and
 * $typeMatrix = ($typeID <= 2) ? 1 : 2, $acuteChronic = ($typeID % 2) ? 'acute' : 'chronic'.
 */
enum PnecDerivationBlock: int
{
    case FreshwaterAcute = 1;
    case FreshwaterChronic = 2;
    case MarineAcute = 3;
    case MarineChronic = 4;

    /**
     * `acute_or_chronic` values of the experimental records shown in the block.
     *
     * @return list<string>
     */
    public function recordTargetTypes(): array
    {
        return $this->isAcute() ? ['acute', 'sub-acute'] : ['chronic', 'sub-chronic'];
    }

    /**
     * `matrix_habitat` values of the experimental records shown in the block (since 2019-11-22 marine blocks use marine data only).
     *
     * @return list<string>
     */
    public function recordCompartments(): array
    {
        return $this->isFreshwater() ? ['freshwater', 'marine water'] : ['marine water'];
    }

    /**
     * `acute_or_chronic` values that select the block's rows in `ecotox_derivation` (legacy getEcotoxDataType()).
     *
     * @return list<string>
     */
    public function derivationTargetTypes(): array
    {
        return $this->isAcute() ? ['acute', 'sub-acute'] : ['chronic', 'sub-chronic', 'not reported'];
    }

    /**
     * `ecotox_vote.type_matrix` and `ecotox_derivation.vote_matrix`: 1 freshwater, 2 marine.
     */
    public function typeMatrix(): int
    {
        return $this->isFreshwater() ? 1 : 2;
    }

    /**
     * `ecotox_derivation.acute_or_chronic` written by "Derive PNEC".
     */
    public function acuteOrChronic(): string
    {
        return $this->isAcute() ? 'acute' : 'chronic';
    }

    public function isAcute(): bool
    {
        return $this->value % 2 === 1;
    }

    public function isFreshwater(): bool
    {
        return $this->value <= 2;
    }

    /**
     * Block heading as legacy shows it (PNEC<sub>fw acute</sub> …), as plain text.
     */
    public function label(): string
    {
        return match ($this) {
            self::FreshwaterAcute => 'PNEC fw acute',
            self::FreshwaterChronic => 'PNEC fw chronic',
            self::MarineAcute => 'PNEC marine acute',
            self::MarineChronic => 'PNEC marine chronic',
        };
    }
}
