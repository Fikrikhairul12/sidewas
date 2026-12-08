<?php

namespace App\Http\Controllers\Snp;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MonevSnpReadService;
use App\Services\SnpDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonevSnpReadController extends Controller
{
    public function monitoring(Request $request, MonevSnpReadService $service, SnpDashboard $dashboard): JsonResponse
    {
        $user = $this->reader($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(SnpDashboard::LABELS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($service->monitoring($user, $dashboard, $filters['status'] ?? null, (int) ($filters['page'] ?? 1)));
    }

    public function detail(Request $request, MonevSnpReadService $service): JsonResponse
    {
        $user = $this->reader($request);
        $year = now('Asia/Jakarta')->year;
        $years = range($year, $year - 4);
        $labels = [
            'review_dewas' => 'Reviu Dewas', 'tl_direksi' => 'TL Direksi',
            'tuntas' => 'Tuntas', 'belum_dikompilasi' => 'Belum Dikompilasi',
        ];
        $filters = array_filter($request->validate([
            'direktorat' => ['nullable', 'integer', 'min:1'],
            'unit_kerja' => ['nullable', 'integer', 'min:1'],
            'komite' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(array_keys($labels))],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', Rule::in($years)],
            'kata_kunci' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]), fn ($value) => $value !== null && $value !== '');

        return response()->json([
            'kompilasi' => $service->paginateKompilasiSnp($user, $filters),
            'opsi_filter' => $service->snpCompilationFilterOptions($user),
            'boleh_kompilasi' => $user->canCreateSnpKompilasi(),
            'status_labels' => $labels,
            'tahun' => $years,
        ]);
    }

    private function reader(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->canManageMonevSnpToken(), 403);

        return $user;
    }
}
