<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;

class EcotoxCREDEvaluationHomeController extends Controller
{
    public function index()
    {
        return view('ecotox.credevaluation.home');
    }
}
