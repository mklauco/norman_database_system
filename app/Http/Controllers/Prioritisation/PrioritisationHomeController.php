<?php

namespace App\Http\Controllers\Prioritisation;

use App\Actions\RefreshDatabaseEntityCountsAction;
use App\Http\Controllers\Controller;

class PrioritisationHomeController extends Controller
{
    //
    public function index()
    {
        return view('prioritisation.home.index');
    }

    public function countAll()
    {
        app(RefreshDatabaseEntityCountsAction::class)->handle(['prioritisation']);

        session()->flash('success', 'Database counts updated successfully');

        return redirect()->back();
    }
}
