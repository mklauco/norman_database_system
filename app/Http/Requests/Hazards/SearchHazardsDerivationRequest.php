<?php

declare(strict_types=1);

namespace App\Http\Requests\Hazards;

class SearchHazardsDerivationRequest extends SearchHazardsSubstanceRequest
{
    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'hazards.derivation.search.filter';
}
