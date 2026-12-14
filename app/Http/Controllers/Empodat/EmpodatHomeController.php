<?php

namespace App\Http\Controllers\Empodat;

use App\Actions\Empodat\GenerateEmpodatStatisticsAction;
use App\Http\Controllers\Controller;
use App\Models\Backend\Template;
use App\Models\DatabaseEntity;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmpodatHomeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        return view('empodat.codhome.index', [
            'recordCounts' => GenerateEmpodatStatisticsAction::latestRecordCounts(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    public function specificIndex($code)
    {
        // Find the database entity by code
        $databaseEntity = DatabaseEntity::where('code', $code)->firstOrFail();

        if (auth()->guest() && ! $databaseEntity->is_public) {
            return redirect()->guest(route('login'));
        }

        abort_unless($databaseEntity->canBeAccessedBy(auth()->user()), 403);

        // Get active templates for this database entity
        $templates = Template::with(['databaseEntity', 'creator'])
            ->where('database_entity_id', $databaseEntity->id)
            ->where('is_active', true)
            ->orderBy('valid_from', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('backend.templates.specific_index', compact('templates', 'databaseEntity'));
    }
}
