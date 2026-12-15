<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Breadth tables: which field was exercised with which kind of value, and which pairs of filters were combined.
 */
final class Coverage
{
    /**
     * @var array<string, array<string, int>>
     */
    private array $fieldClass = [];

    /**
     * @var array<string, int>
     */
    private array $pairs = [];

    /**
     * @param  array<string, string>  $tags  field => intended value class
     */
    public function tags(array $tags): void
    {
        foreach ($tags as $field => $class) {
            $this->fieldClass[$field][$class] = ($this->fieldClass[$field][$class] ?? 0) + 1;
        }
    }

    /**
     * @param  list<string>  $active  fields that carried a good, non-empty value in a good request
     */
    public function combination(array $active): void
    {
        $active = array_values(array_unique($active));
        sort($active);
        $count = count($active);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $key = $active[$i].'|'.$active[$j];
                $this->pairs[$key] = ($this->pairs[$key] ?? 0) + 1;
            }
        }
    }

    /**
     * @return list<string>
     */
    public function render(): array
    {
        $lines = ['', 'BREADTH 1: field x value class (requests sent; EMPTY = the run is incomplete here)'];
        $header = str_pad('field', 32);
        foreach (Values::CLASSES as $class) {
            $header .= str_pad($class, 14);
        }
        $lines[] = $header;
        $emptyCells = 0;
        foreach (Values::FIELDS as $field) {
            $row = str_pad($field, 32);
            foreach (Values::CLASSES as $class) {
                $n = $this->fieldClass[$field][$class] ?? 0;
                $emptyCells += $n === 0 ? 1 : 0;
                $row .= str_pad($n === 0 ? 'EMPTY' : (string) $n, 14);
            }
            $lines[] = $row;
        }
        $lines[] = "empty cells: {$emptyCells}";

        $fields = ['substances', 'countrySearch', 'matrixSearch', 'sourceSearch', 'categoriesSearch', 'concentrationIndicatorSearch',
            'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch', 'analyticalMethodSearch',
            'qualityAnalyticalMethodsSearch', 'fileSearch', 'year_from', 'year_to', 'displayOption', 'page'];
        sort($fields);
        $lines[] = '';
        $lines[] = 'BREADTH 2: pairs of filters combined with good values in good requests (EMPTY = never combined)';
        $empty = [];
        $total = 0;
        $covered = 0;
        $count = count($fields);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $total++;
                $n = $this->pairs[$fields[$i].'|'.$fields[$j]] ?? 0;
                if ($n === 0) {
                    $empty[] = $fields[$i].' + '.$fields[$j];
                } else {
                    $covered++;
                }
            }
        }
        $lines[] = "pairs covered: {$covered} of {$total}";
        foreach ($empty as $pair) {
            $lines[] = '  EMPTY: '.$pair;
        }

        return $lines;
    }
}
