<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hazards;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hazards\HazardsDerivationVoteRequest;
use App\Http\Requests\Hazards\HazardsRemoveVoteRequest;
use App\Http\Requests\Hazards\SearchHazardsDerivationRequest;
use App\Models\Hazards\ComptoxSubstanceData;
use App\Models\Hazards\DerivationSelection;
use App\Services\Hazards\HazardsClassificationService;
use App\Services\Hazards\HazardsDerivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class HazardsDerivationController extends Controller
{
    public function __construct(
        private readonly HazardsDerivationService $derivationService,
        private readonly HazardsClassificationService $classificationService
    ) {}

    /**
     * Refill the filter form from the flashed input of a failed search validation,
     * dropping anything that is not a scalar (or a list of scalars).
     */
    private function restoreOldFilterInput(Request $request): void
    {
        $old = $request->session()->getOldInput();
        if (! is_array($old) || $old === []) {
            return;
        }

        $restored = [];
        foreach (['substances'] as $field) {
            if (isset($old[$field]) && is_array($old[$field])) {
                $restored[$field] = array_values(array_filter($old[$field], 'is_scalar'));
            }
        }
        foreach ([] as $field) {
            if (isset($old[$field]) && is_scalar($old[$field])) {
                $restored[$field] = $old[$field];
            }
        }

        $request->merge($restored);
    }

    public function filter(Request $request)
    {
        $this->restoreOldFilterInput($request);

        return view('hazards.derivation.filter', [
            'request' => $request,
        ]);
    }

    public function search(SearchHazardsDerivationRequest $request): RedirectResponse
    {
        return redirect()->route('hazards.derivation.index', [
            'susdatSubstanceId' => $request->substanceId(),
        ]);
    }

    public function index(Request $request, string $susdatSubstanceId)
    {
        $substanceId = (int) $susdatSubstanceId;

        $data = $this->derivationService->getDerivationPageData(
            $substanceId,
            (int) ($request->user()?->id ?? 0)
        );

        return view('hazards.derivation.index', [
            'susdatSubstanceId' => $substanceId,
            'substance' => $data['substance'],
            'candidates' => $data['candidates'],
            'currentAuto' => $data['current_auto'],
            'currentVotes' => $data['current_votes'],
            'votedMap' => $data['voted_map'],
        ]);
    }

    public function vote(HazardsDerivationVoteRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $selection = $this->derivationService->storeVote(
            susdatSubstanceId: (int) $data['susdat_substance_id'],
            bucket: (string) $data['bucket'],
            hazardsSubstanceDataId: (int) $data['hazards_substance_data_id'],
            userId: (int) $request->user()->id,
            metadataOverrides: $request->metadataOverrides(),
            userName: $request->editorName(),
            dataRow: $request->dataRow()
        );

        $this->classificationService->run((int) $selection->susdat_substance_id);

        return back()->with('success', 'Derivation vote stored.');
    }

    public function removeVote(HazardsRemoveVoteRequest $request): RedirectResponse
    {
        $user = $request->user();
        $selectionId = (int) $request->validated('selection_id');
        $isAdmin = $user->hasAnyRole(['super_admin', 'admin']);

        $selection = DerivationSelection::query()->find($selectionId);
        $removed = $this->derivationService->removeVote($selectionId, $isAdmin ? null : (int) $user->id);

        if (! $removed) {
            abort(403, 'You can only remove your own votes.');
        }

        if ($isAdmin) {
            Log::info('Hazards derivation vote removed by an administrator', [
                'actor_user_id' => $user->id,
                'selection_id' => $selectionId,
            ]);
        }

        if ($selection) {
            $this->classificationService->run((int) $selection->susdat_substance_id);
        }

        return back()->with('success', 'Derivation vote removed.');
    }

    public function substanceDataJson(int $id): JsonResponse
    {
        $row = ComptoxSubstanceData::with(['substance', 'editorUser:id,first_name,last_name'])->find($id);
        if (! $row) {
            return response()->json(['error' => 'Record not found'], 404);
        }

        return response()->json($row);
    }

    public function metadataShow(int $selectionId)
    {
        $selection = DerivationSelection::with(['hazardsSubstanceData', 'substance', 'user'])->find($selectionId);
        if (! $selection) {
            abort(404);
        }

        $metadata = $this->derivationService->getMetadataForSelection($selectionId);
        if (! $metadata) {
            abort(404);
        }

        $substance = $selection->substance;
        $row = $selection->hazardsSubstanceData;

        return view('hazards.derivation.metadata', [
            'selection' => $selection,
            'metadata' => $metadata,
            'withdrawn' => $row?->withdrawn_at !== null,
            'substance' => (object) [
                'prefixed_code' => $substance?->prefixed_code,
                'substance_name' => $substance?->display_name ?? $substance?->name ?? $metadata->substance_name ?? $row?->substance_name,
                'cas_no' => $substance?->formatted_cas ?? $metadata->cas_number ?? $row?->cas_no,
                'inchikey' => $substance?->stdinchikey ?? $row?->inchikey,
            ],
        ]);
    }

    public function metadataJson(int $selectionId): JsonResponse
    {
        $metadata = $this->derivationService->getMetadataForSelection($selectionId);
        if (! $metadata) {
            return response()->json(['error' => 'Metadata not found'], 404);
        }

        return response()->json($metadata);
    }
}
