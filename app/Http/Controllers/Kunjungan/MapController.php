<?php

namespace App\Http\Controllers\Kunjungan;

use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Services\Identity\CurrentEmployeeResolver;
use App\Services\Kunjungan\DashboardService;
use App\Services\Kunjungan\VisitMapService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MapController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardService $dashboard,
        CurrentEmployeeResolver $resolver,
        VisitMapService $map,
    ): View {
        $user = $request->user();
        $employee = $resolver->find($user);
        $markers = $map->markers($user, $employee);

        $base = $dashboard->scopeFor($user, $employee)->with(['destinationUnit', 'destinations', 'picUnitKerja.direktorat'])->withCount('participants');
        $sections = [
            'upcoming' => (clone $base)->where('status', VisitStatus::APPROVED->value)->where('start_at', '>', now())->orderBy('start_at')->limit(4)->get(),
            'ongoing' => (clone $base)->where('status', VisitStatus::ONGOING->value)->latest('start_at')->limit(4)->get(),
            'waiting' => (clone $base)->where('status', VisitStatus::WAITING_REPORT->value)->latest('end_at')->limit(4)->get(),
            'completed' => (clone $base)->where('status', VisitStatus::COMPLETED->value)->latest('end_at')->limit(4)->get(),
        ];

        return view('kunjungan.visits.map', compact('markers', 'sections'));
    }
}
