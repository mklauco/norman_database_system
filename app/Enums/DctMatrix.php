<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The matrices of a dataset with the official codes of the legacy system.
 * One choice fills both columns of `files`: `list_type` (the name) and `matrice_dct` (the code).
 */
enum DctMatrix: int
{
    case SurfaceWater = 1;
    case GroundWater = 2;
    case WasteWater = 3;
    case Sediments = 4;
    case SuspendedMatter = 5;
    case SewageSludge = 6;
    case Soil = 7;
    case Biota = 8;
    case Air = 9;
    case OutdoorAir = 10;
    case DrinkingWater = 100;

    public function label(): string
    {
        return match ($this) {
            self::SurfaceWater => 'Surface water',
            self::GroundWater => 'Ground water',
            self::WasteWater => 'Waste water',
            self::Sediments => 'Sediments',
            self::SuspendedMatter => 'Suspended matter',
            self::SewageSludge => 'Sewage sludge',
            self::Soil => 'Soil',
            self::Biota => 'Biota',
            self::Air => 'Air',
            self::OutdoorAir => 'Outdoor air',
            self::DrinkingWater => 'Drinking water',
        };
    }

    /**
     * @return array<int, string> code => name
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * True when the stored text and code are exactly one official pair.
     */
    public static function isOfficialPair(?string $listType, mixed $code): bool
    {
        $matrix = is_numeric($code) ? self::tryFrom((int) $code) : null;

        return $matrix !== null && trim((string) $listType) === $matrix->label();
    }
}
