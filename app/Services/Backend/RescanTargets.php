<?php

declare(strict_types=1);

namespace App\Services\Backend;

/**
 * Where the records of a dataset are stored, per database (`database_entities.code`). Every record table stores
 * the id of the dataset in `file_id`.
 *
 * sourceBy / methodBy: 'column' = distinct values of a column of the record table, 'file' = rows of the source table
 * that carry the id of the dataset, null = the database has none.
 */
final readonly class RescanTargets
{
    public function __construct(
        public string $table,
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
        $ecotoxMain = new self('ecotox_main_3');

        return [
            'empodat' => new self('empodat_main', 'empodat_data_sources', 'data_source_id', 'column', 'empodat_analytical_methods', 'method_id', 'column'),
            'arbg.bacteria' => new self('arbg_bacteria_main', 'arbg_bacteria_data_source', 'source_id', 'column', 'arbg_analytical_method', 'method_id', 'column'),
            'arbg.gene' => new self('arbg_gene_main', 'arbg_gene_data_source', 'source_id', 'column', 'arbg_analytical_method', 'method_id', 'column'),
            'literature' => new self('literature_temp_main'),
            'empodat_suspect' => new self('empodat_suspect_main', 'empodat_suspect_data_source', null, 'file'),
            'passive' => new self('passive_sampling_main', 'passive_data_source', 'org_id', 'column', 'passive_analytical_method', 'am_id', 'column'),
            'indoor' => new self('indoor_main', 'indoor_data_source', 'id_data', 'column', 'indoor_analytical_method', 'id_method', 'column'),
            'bioassay' => new self('bioassay_field_studies', 'bioassay_monitor_data_source', 'm_ds_id', 'column'),
            'bioactivity' => new self('bioactivities'),
            'ecotox' => $ecotoxMain,
            'ecotox.ecotox' => $ecotoxMain,
            'ecotox.pnec' => new self('ecotox_lowest_pnec'),
            'ecotox.pnec3' => new self('ecotox_pnec3'),
            'sars' => new self('sars_cov_main'),
            'sle' => new self('suspect_list_exchanges', 'suspect_list_exchange_sources', 'source_id', 'column'),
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
        return 'Finds the records by the number of this dataset.';
    }

    /**
     * The data of the page (Alpine).
     *
     * @return array{table: string, sentence: string, sourceTable: ?string, methodTable: ?string}
     */
    public function toPage(): array
    {
        return [
            'table' => $this->table,
            'sentence' => $this->linkSentence(),
            'sourceTable' => $this->sourceTable,
            'methodTable' => $this->methodTable,
        ];
    }
}
