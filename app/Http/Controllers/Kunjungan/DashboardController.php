<?php

namespace App\Http\Controllers\Kunjungan;

use App\Http\Controllers\Controller;
use App\Services\Kunjungan\DashboardService;
use App\Services\Kunjungan\VisitMapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard, VisitMapService $map): View
    {
        $user = $request->user();
        $monev = $user->canViewAllVisits() ? $this->monevArchive() : null;

        if ($monev !== null && $request->query('view') !== 'operasional') {
            return view('kunjungan.dashboard-monev', ['monev' => $monev]);
        }

        $data = $dashboard->data($user);

        return view('kunjungan.dashboard', [
            ...$data,
            'markers' => $map->markers($user, $data['employee'], visitedOnly: true),
            'monevAvailable' => $monev !== null,
        ]);
    }

    private function monevArchive(): ?array
    {
        $archive = Storage::disk('local')->json('monev/2026.json');

        if (! is_array($archive) || ($archive['year'] ?? null) !== 2026) {
            return null;
        }

        foreach (['members', 'offices', 'trips', 'reports'] as $section) {
            if (! is_array($archive[$section] ?? null) || ! array_is_list($archive[$section])) {
                return null;
            }
        }

        return $archive['trips'] === [] ? null : $archive;
    }
}
