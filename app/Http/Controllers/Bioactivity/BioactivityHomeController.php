<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bioactivity;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class BioactivityHomeController extends Controller
{
    /**
     * Display the Bioactivity module home page.
     */
    public function index(): View
    {
        return view('bioactivity.home.index');
    }
}
