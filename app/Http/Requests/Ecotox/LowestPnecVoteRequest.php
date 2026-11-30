<?php

declare(strict_types=1);

namespace App\Http\Requests\Ecotox;

use App\Services\Ecotox\LowestPnecVoteService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The votes of one matrix block of the Quality Target page (W31): the substance, the matrix 1-4 and a vote 0-3 per
 * candidate (`votes[der:12]`, `votes[pnec:EPA…]`, `votes[calc:7]`). Which keys are candidates and that each non-zero
 * vote is used once is checked by the service.
 */
class LowestPnecVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasAnyRole(LowestPnecVoteService::ROLES);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'substance' => ['required', 'integer', 'exists:susdat_substances,id'],
            'matrix' => ['required', 'integer', 'between:1,4'],
            'votes' => ['required', 'array', 'min:1', 'max:500'],
            'votes.*' => ['required', 'integer', 'between:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'votes.*.between' => 'A vote must be a number from 0 to 3.',
            'votes.*.integer' => 'A vote must be a number from 0 to 3.',
            'votes.required' => 'There is nothing to vote on.',
        ];
    }
}
