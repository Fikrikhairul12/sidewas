<?php

namespace App\Http\Controllers\Snp;

use App\Http\Controllers\Controller;
use App\Models\SnpRecord;
use App\Services\SnpDashboard;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardSnpController extends Controller
{
    public function index(Request $request, SnpDashboard $dashboard): View
    {
        abort_unless($request->user()?->canAccessSnpPerekaman(), 403);

        $period = $this->period($request);

        return view('layouts.snp.dashboard', $dashboard->summary($period) + [
            'period' => $period,
            'periods' => SnpRecord::PERIODE_DEWAS,
        ]);
    }

    public function detail(Request $request, SnpDashboard $dashboard): View
    {
        abort_unless($request->user()?->canAccessSnpPerekaman(), 403);

        $period = $this->period($request);
        ['entries' => $entries, 'units' => $units, 'committeeLabels' => $committeeLabels] = $dashboard->snapshot($period, includeDetail: true);
        $query = array_filter(Arr::only($request->query(), [
            'tampilan', 'tahun', 'komite_id', 'area_id', 'direktorat_id', 'unit_id', 'keyword', 'urut', 'arah',
        ]), 'is_string');
        $modes = ['kompilasi', 'status', 'proses'];
        $mode = in_array($query['tampilan'] ?? '', $modes, true) ? $query['tampilan'] : 'kompilasi';
        $years = $entries->pluck('year')->unique()->sort(SORT_NATURAL)->values();
        $allItems = $entries->pluck('items')->collapse();
        $inProgress = $allItems->whereIn('state', SnpDashboard::IN_PROGRESS);
        $progressByCommittee = $inProgress->groupBy('committee_ids')->map->count();
        $area = $this->filterId($query['area_id'] ?? '');
        $committee = $this->filterId($query['komite_id'] ?? '');
        $unit = $this->filterId($query['unit_id'] ?? '');
        $directorate = $this->filterId($query['direktorat_id'] ?? '');
        $year = $query['tahun'] ?? '';
        $keyword = Str::substr(trim($query['keyword'] ?? ''), 0, 200);

        $rows = $entries->flatMap(function (array $entry) use ($mode, $year, $area, $committee, $unit, $directorate, $keyword, $units, $committeeLabels): array {
            if (($area !== null && $entry['area_id'] !== $area) || ($year !== '' && $entry['year'] !== $year)) {
                return [];
            }

            $record = $entry['record'];
            $recordText = implode(' ', [$record->id_snp, $record->nomor_surat, $record->perihal_surat, $record->cluster?->nama_cluster, $record->subCluster?->nama_sub_cluster]);
            $items = $entry['items']->filter(fn (array $item): bool => ($mode !== 'proses' || in_array($item['state'], SnpDashboard::IN_PROGRESS, true))
                && ($committee === null || in_array($committee, $item['committee_ids'], true))
                && ($unit === null || in_array($unit, $item['unit_ids'], true))
                && ($directorate === null || $units->only($item['unit_ids'])->pluck('direktorat_id')->contains($directorate)));
            if ($items->isEmpty() && ($mode === 'proses' || $unit !== null || $committee !== null || $directorate !== null)) {
                return [];
            }

            if ($keyword !== '' && ! Str::contains($recordText, $keyword, ignoreCase: true)) {
                $items = $items->filter(fn (array $item): bool => Str::contains(implode(' ', [
                    $item['butir']->id_butir_snp,
                    strip_tags($item['butir']->butir_snp ?? ''),
                    $units->only($item['unit_ids'])->pluck('nama_unit')->implode(' '),
                    $units->only($item['unit_ids'])->pluck('kode_unit')->implode(' '),
                    implode(' ', Arr::only($committeeLabels, $item['committee_ids'])),
                ]), $keyword, ignoreCase: true));
                if ($items->isEmpty()) {
                    return [];
                }
            }

            if ($mode === 'proses') {
                return $items->map(fn (array $item): array => ['entry' => $entry, 'item' => $item])->values()->all();
            }

            return [['entry' => $entry, 'item' => null]];
        });

        $sort = $query['urut'] ?? '';
        $direction = ($query['arah'] ?? '') === 'naik' ? 'naik' : 'turun';
        $sortColumns = [
            'tahun' => 'entry.year',
            'nomor' => 'entry.record.nomor_surat',
            'perihal' => 'entry.record.perihal_surat',
            'area' => 'entry.record.cluster.nama_cluster',
            'selesai' => 'entry.counts.selesai',
            'status' => 'entry.record.status',
            'butir' => 'item.butir.id_butir_snp',
        ];
        if (isset($sortColumns[$sort])) {
            $rows = $rows->sortBy($sortColumns[$sort], SORT_NATURAL | SORT_FLAG_CASE, $direction === 'turun')->values();
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, [
            'path' => route('snp.dashboard.detail'),
            'query' => array_filter($query + ['periode_dewas' => $period], fn ($value): bool => $value !== null && $value !== ''),
        ]);

        return view('layouts.snp.dashboard-detail', [
            'period' => $period,
            'periods' => SnpRecord::PERIODE_DEWAS,
            'mode' => $mode,
            'committee' => $committee,
            'committeeLabels' => $committeeLabels,
            'progressByCommittee' => $progressByCommittee,
            'progressCount' => $inProgress->count(),
            'letterCount' => $entries->count(),
            'years' => $years,
            'year' => $year,
            'keyword' => $keyword,
            'rows' => $rows,
            'units' => $units,
            'query' => $query,
            'sort' => $sort,
            'direction' => $direction,
            'scopeLabels' => array_filter([
                $area === null ? null : ($entries->firstWhere('area_id', $area)['record']->cluster?->nama_cluster ?? 'Area belum ditetapkan'),
                $unit === null ? null : $units->get($unit)?->nama_unit,
                $directorate === null ? null : $units->pluck('direktorat')->filter()->keyBy('id')->get($directorate)?->nama_direktorat,
            ]),
        ]);
    }

    private function period(Request $request): ?string
    {
        $period = $request->query('periode_dewas');

        return is_string($period) && isset(SnpRecord::PERIODE_DEWAS[$period]) ? $period : null;
    }

    private function filterId(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }
}
