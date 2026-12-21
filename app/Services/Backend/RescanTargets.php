<?php

declare(strict_types=1);

namespace App\Services\Backend;

/**
 * Where the records of a dataset are stored, per database (`database_entities.code`).
 *
 * link:
 *  - file_id: the record table stores the id of the dataset, the link is exact.
 *  - range: the table does not know the dataset, the records are the rows between the first and last id of the dataset.
 *  - sars: through sars_cov_file_uploads (the file name), without a matching upload the range is used.
 *
 * sourceBy / methodBy: 'column' = distinct values of a column of the record table, 'file' = rows of the source table
 * that carry the id of the dataset, null = the database has none.
 */
final readonly class RescanTargets
{
    public const LINK_FILE_ID = 'file_id';

    public const LINK_RANGE = 'range';

    public const LINK_SARS = 'sars';

    public function __construct(
        public string $table,
        public string $link,
        public ?string $sourceTable = null,
        public ?string $sourceColumn = null,
        public ?string $sourceBy = null,
        public ?string $methodTable = null,
        public ?string $methodColumn = null,
        public ?string $methodBy = null,
    ) {}

    /**
     * @return array<string, self>
     */
    public static function map(): array
    {
        $ecotoxMain = new self('ecotox_main_3', self::LINK_RANGE);

        return [
            'empodat' => new self('empodat_main', self::LINK_FILE_ID, 'empodat_data_sources', 'data_source_id', 'column', 'empodat_analytical_methods', 'method_id', 'column'),
            'arbg.bacteria' => new self('arbg_bacteria_main', self::LINK_FILE_ID, 'arbg_bacteria_data_source', 'source_id', 'column', 'arbg_analytical_method', 'method_id', 'column'),
            'arbg.gene' => new self('arbg_gene_main', self::LINK_FILE_ID, 'arbg_gene_data_source', 'source_id', 'column', 'arbg_analytical_method', 'method_id', 'column'),
            'literature' => new self('literature_temp_main', self::LINK_FILE_ID),
            'empodat_suspect' => new self('empodat_suspect_main', self::LINK_FILE_ID, 'empodat_suspect_data_source', null, 'file'),
            'passive' => new self('passive_sampling_main', self::LINK_RANGE, 'passive_data_source', 'org_id', 'column', 'passive_analytical_method', 'am_id', 'column'),
            'indoor' => new self('indoor_main', self::LINK_RANGE, 'indoor_data_source', 'id_data', 'column', 'indoor_analytical_method', 'id_method', 'column'),
            'bioassay' => new self('bioassay_field_studies', self::LINK_RANGE, 'bioassay_monitor_data_source', 'm_ds_id', 'column'),
            'bioactivity' => new self('bioactivities', self::LINK_RANGE),
            'ecotox' => $ecotoxMain,
            'ecotox.ecotox' => $ecotoxMain,
            'ecotox.pnec' => new self('ecotox_lowest_pnec', self::LINK_RANGE),
            'ecotox.pnec3' => new self('ecotox_pnec3', self::LINK_RANGE),
            'sars' => new self('sars_cov_main', self::LINK_SARS),
            'sle' => new self('suspect_list_exchanges', self::LINK_RANGE, 'suspect_list_exchange_sources', 'source_id', 'column'),
        ];
    }

    public static function find(?string $code): ?self
    {
        return $code === null ? null : (self::map()[$code] ?? null);
    }

    public function hasSources(): bool
    {
        return $this->sourceBy !== null;
    }

    public function hasMethods(): bool
    {
        return $this->methodBy !== null;
    }

    /**
     * One sentence for the page about how the records are found.
     */
    public function linkSentence(): string
    {
        return match ($this->link) {
            self::LINK_FILE_ID => 'Finds the records by the number of this dataset.',
            self::LINK_SARS => 'Finds the records by the file name.',
            default => 'Finds the records between the first and last ID below.',
        };
    }

    /**
     * The data of the page (Alpine).
     *
     * @return array{table: string, link: string, sentence: string, sourceTable: ?string, methodTable: ?string}
     */
    public function toPage(): array
    {
        return [
            'table' => $this->table,
            'link' => $this->link,
            'sentence' => $this->linkSentence(),
            'sourceTable' => $this->sourceTable,
            'methodTable' => $this->methodTable,
        ];
    }
}
