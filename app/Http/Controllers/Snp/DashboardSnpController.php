<?php

namespace App\Http\Controllers\Snp;

use App\Http\Controllers\Controller;
use App\Models\SnpRecord;
use App\Services\SnpDashboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardSnpController extends Controller
{
    public function index(Request $request, SnpDashboard $dashboard): View
    {
        abort_unless($request->user()?->canAccessSnpPerekaman(), 403);

        $period = $request->query('periode_dewas');
        $period = is_string($period) && isset(SnpRecord::PERIODE_DEWAS[$period]) ? $period : null;

        return view('layouts.snp.dashboard', $dashboard->summary($period) + [
            'period' => $period,
            'periods' => SnpRecord::PERIODE_DEWAS,
        ]);
    }
}
