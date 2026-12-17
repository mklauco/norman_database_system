<?php

declare(strict_types=1);

namespace App\Http\Requests\ARBG;

use App\Models\ARBG\GeneDataSource;
use App\Models\ARBG\GeneMain;
use Illuminate\Validation\Rule;

class SearchGeneRequest extends SearchArbgRequest
{
    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'arbg.gene.search.filter';

    /**
     * @return list<string>
     */
    protected function listFields(): array
    {
        return ['countrySearch', 'matrixSearch', 'organisationSearch', 'geneNameSearch'];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function itemRules(): array
    {
        return [
            ...$this->commonItemRules(),
            'organisationSearch' => ['string', 'max:255', Rule::exists(GeneDataSource::class, 'organisation')],
            'geneNameSearch' => ['string', 'max:255', Rule::exists(GeneMain::class, 'gene_name')],
        ];
    }
}
