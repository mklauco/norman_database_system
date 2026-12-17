<?php

declare(strict_types=1);

namespace App\Http\Requests\Hazards;

class SearchHazardsClassificationRequest extends SearchHazardsSubstanceRequest
{
    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'hazards.classification.search.filter';
}
