<?php

namespace App\Http\Controllers\Kunjungan;

use App\Http\Controllers\Controller;
use App\Services\Kunjungan\DashboardService;
use App\Services\Kunjungan\VisitMapService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard, VisitMapService $map): View
    {
        $user = $request->user();
        $data = $dashboard->data($user);

        return view('kunjungan.dashboard', [
            ...$data,
            'markers' => $map->markers($user, $data['employee'], visitedOnly: true),
        ]);
    }
}
