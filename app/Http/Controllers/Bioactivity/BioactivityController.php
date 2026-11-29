<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bioactivity;

use App\Http\Controllers\Controller;
use App\Models\Bioactivity\Bioactivity;
use App\Services\Bioactivity\BioactivityRecordFormatter;
use Illuminate\View\View;

class BioactivityController extends Controller
{
    public function __construct(private readonly BioactivityRecordFormatter $formatter) {}

    public function show(Bioactivity $bioactivity): View
    {
        $bioactivity->load($this->formatter->relations());

        return view('bioactivity.show', [
            'bioactivity' => $bioactivity,
            'sections' => $this->formatter->sections($bioactivity),
        ]);
    }
}
