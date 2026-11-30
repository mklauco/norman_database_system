<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\PNEC3;
use App\Services\Ecotox\PnecDerivationReadService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EcotoxPnecDerivationController extends Controller
{
    public function __construct(private readonly PnecDerivationReadService $reader) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'new' => ['nullable', 'boolean'],
        ]);

        $search = trim((string) ($validated['q'] ?? ''));
        $search = mb_strlen($search) >= 3 ? $search : null;
        $onlyNew = (bool) ($validated['new'] ?? false);

        $substances = $this->reader
            ->substances($search, $onlyNew, (int) $request->user()->id)
            ->withQueryString();

        return view('ecotox.pnecderivation.index', [
            'substances' => $substances,
            'search' => $search,
            'onlyNew' => $onlyNew,
            'searchTooShort' => trim((string) ($validated['q'] ?? '')) !== '' && $search === null,
        ]);
    }

    public function show(int $substanceId): View
    {
        $substance = $this->reader->substance($substanceId);
        abort_if($substance === null, 404);

        return view('ecotox.pnecderivation.show', ['substance' => $substance]);
    }

    public function countAll(): RedirectResponse
    {
        DatabaseEntity::where('code', 'ecotox.pnec3')->update([
            'last_update' => PNEC3::max('updated_at'),
            'number_of_records' => PNEC3::count(),
        ]);
        session()->flash('success', 'Database counts updated successfully');

        return redirect()->back();
    }
}
