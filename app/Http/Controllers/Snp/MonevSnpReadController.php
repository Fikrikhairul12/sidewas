<?php

namespace App\Http\Controllers\Snp;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MonevSnpReadService;
use App\Services\SnpDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonevSnpReadController extends Controller
{
    public function monitoring(Request $request, MonevSnpReadService $service, SnpDashboard $dashboard): JsonResponse
    {
        $user = $this->reader($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(SnpDashboard::LABELS))],
            'kode_unit' => ['sometimes', 'required', 'array', 'min:1', 'max:100'],
            'kode_unit.*' => ['required', 'string', 'max:100'],
            'kode_komite' => ['sometimes', 'required', 'string', 'max:100'],
            'kata_kunci' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($service->monitoring(
            $user,
            $dashboard,
            $filters['status'] ?? null,
            (int) ($filters['page'] ?? 1),
            $filters['kata_kunci'] ?? null,
            $filters['kode_unit'] ?? null,
            $filters['kode_komite'] ?? null,
        ));
    }

    public function report(Request $request, MonevSnpReadService $service, SnpDashboard $dashboard): JsonResponse
    {
        $request->validate(['include_items' => ['nullable', 'boolean']]);

        return response()->json($service->report($this->reader($request), $dashboard, $request->boolean('include_items')));
    }

    public function detail(Request $request, MonevSnpReadService $service): JsonResponse
    {
        $user = $this->reader($request);
        $year = now('Asia/Jakarta')->year;
        $years = range($year, $year - 4);
        $labels = [
            'review_dewas' => 'Reviu Dewas', 'tl_direksi' => 'TL Direksi',
            'tuntas' => 'Tuntas', 'belum_dikompilasi' => 'Belum Dikompilasi',
            'jatuh_tempo_14_hari' => 'Jatuh Tempo 14 Hari',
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

    public function compilationImage(Request $request, MonevSnpReadService $service, int $compilation, int $image): StreamedResponse
    {
        $reference = $service->compilationImage($this->reader($request), $compilation, $image);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($reference['path']), 404);

        return $disk->response($reference['path'], null, [
            'Content-Type' => str_ends_with($reference['path'], '.png') ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function reader(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->canManageMonevSnpToken(), 403);

        return $user;
    }
}
