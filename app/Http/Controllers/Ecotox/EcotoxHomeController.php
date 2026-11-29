<?php

namespace App\Http\Controllers\Ecotox;

use App\Actions\Ecotox\GenerateEcotoxStatisticsAction;
use App\Actions\RefreshDatabaseEntityCountsAction;
use App\Http\Controllers\Controller;
use App\Models\Ecotox\EcotoxSubstanceDistinct;
use App\Models\Ecotox\EcotoxSubstanceDistinctPnec3;
use App\Models\Statistic;
use Illuminate\Http\Request;
use Throwable;

class EcotoxHomeController extends Controller
{
    /**
     * The Ecotox home page; the four totals come from the nightly statistics row (legacy index.php counted them live).
     */
    public function index()
    {
        $totals = Statistic::query()
            ->where('key', GenerateEcotoxStatisticsAction::STATISTIC_KEY)
            ->value('meta_data') ?? [];

        return view('ecotox.home.index', ['totals' => $totals]);
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        //
    }

    public function show(string $id)
    {
        //
    }

    public function edit(string $id)
    {
        //
    }

    public function update(Request $request, string $id)
    {
        //
    }

    public function destroy(string $id)
    {
        //
    }

    public function syncNewSubstances()
    {

        try {
            // Call the static method from the model
            $newCount = EcotoxSubstanceDistinct::syncNewSubstances();

            // Return success response
            session()->flash('success', 'Database counts updated successfully');

            return redirect()->back();
        } catch (\Exception $e) {
            // Return error response
            session()->flash('failure', 'Query logging error: '.$e->getMessage());

            return redirect()->back();
        }

    }

    public function syncNewSubstancesPnec3()
    {
        try {
            // Call the static method from the PNEC3 model
            $newCount = EcotoxSubstanceDistinctPnec3::syncNewSubstances();

            // Return success response
            session()->flash('success', 'PNEC3 distinct substances synced successfully. '.$newCount.' new substances added.');

            return redirect()->back();
        } catch (\Exception $e) {
            // Return error response
            session()->flash('failure', 'PNEC3 sync error: '.$e->getMessage());

            return redirect()->back();
        }
    }

    public function countAll()
    {
        app(RefreshDatabaseEntityCountsAction::class)->handle(['ecotox', 'ecotox.ecotox', 'ecotox.pnec', 'ecotox.pnec3']);

        try {
            app(GenerateEcotoxStatisticsAction::class)->handle();

            session()->flash('success', 'Database counts updated successfully');
        } catch (Throwable $exception) {
            session()->flash('failure', $exception->getMessage());
        }

        return redirect()->back();
    }
}
