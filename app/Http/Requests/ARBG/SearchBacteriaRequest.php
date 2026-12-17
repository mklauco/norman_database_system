<?php

declare(strict_types=1);

namespace App\Http\Requests\ARBG;

use App\Models\ARBG\BacteriaDataSource;
use App\Models\ARBG\DataBacterialGroup;
use Illuminate\Validation\Rule;

class SearchBacteriaRequest extends SearchArbgRequest
{
    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'arbg.bacteria.search.filter';

    /**
     * @return list<string>
     */
    protected function listFields(): array
    {
        return ['countrySearch', 'matrixSearch', 'organisationSearch', 'bacterialGroupSearch'];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function itemRules(): array
    {
        return [
            ...$this->commonItemRules(),
            'organisationSearch' => ['string', 'max:255', Rule::exists(BacteriaDataSource::class, 'organisation')],
            'bacterialGroupSearch' => $this->idItemRules(Rule::exists(DataBacterialGroup::class, 'id')),
        ];
    }
}
