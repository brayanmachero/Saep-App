<?php

namespace App\Http\Controllers;

use App\Support\PdrDashboardNavigation;

class PdrIndicatorsController extends Controller
{
    public function index()
    {
        $views = PdrDashboardNavigation::available(auth()->user());
        abort_if($views === [], 403);

        return view('indicadores-pdr.index', compact('views'));
    }
}
