<?php

namespace App\Http\Controllers\Ragab;

use App\Http\Controllers\Controller;
use App\Models\RagabButir;
use App\Models\User;
use App\Services\SnpButirContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonevRagabController extends Controller
{
    private const STATUSES = [
        'terbit' => 'Terbit',
        'dalam_proses' => 'Dalam Proses',
        'diusulkan_tuntas' => 'Diusulkan Tuntas',
        'selesai_tuntas' => 'Selesai Tuntas',
    ];

    public function index(Request $request, SnpButirContent $content): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'kata_kunci' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->visible($request->user());
        $summary = [
            'surat' => (clone $query)->distinct()->count('id_ragab'),
            'butir' => (clone $query)->count(),
        ];
        $query->when(filled($filters['status'] ?? null), fn (Builder $rows) => $rows->where('status', $filters['status']));
        $query->when(filled($filters['kata_kunci'] ?? null), function (Builder $rows) use ($filters): void {
            $term = '%'.$filters['kata_kunci'].'%';
            $rows->where(fn (Builder $search) => $search
                ->where('id_butir_ragab', 'like', $term)
                ->orWhere('agenda_ragab', 'like', $term)
                ->orWhere('keputusan_ragab', 'like', $term)
                ->orWhereHas('record', fn (Builder $record) => $record
                    ->where('nomor_surat', 'like', $term)->orWhere('perihal_surat', 'like', $term)));
        });

        return response()->json([
            'ringkasan' => $summary,
            'status_labels' => self::STATUSES,
            'butir' => $query->with('record')->orderByDesc('id')->paginate(15)
                ->through(fn (RagabButir $butir) => $this->item($butir, $content)),
        ]);
    }

    public function show(Request $request, int $butir, SnpButirContent $content): JsonResponse
    {
        $user = $request->user();
        $item = $this->visible($user)->with(['record', 'butirPics.unitKerja', 'tindakLanjuts.unitKerja', 'reviews'])
            ->findOrFail($butir);
        $units = $item->butirPics->where('jenis_pic', 'unit')->whereNotNull('unitKerja')
            ->unique('unit_kerja_id')->values();
        $canWrite = $user->canCreateRagabTindakLanjutForButir($item);
        $writableUnits = $this->canManageRagab($user) ? $item->picUnitKerjaIds() : $user->unitKerjaIds();

        return response()->json([
            'butir' => $this->item($item, $content) + [
                'keputusan_html' => preg_replace('/<img\\b[^>]*>/i', '', $content->html($item->keputusan_ragab)),
            ],
            'pic' => $units->map(fn ($pic) => [
                'id' => $pic->unit_kerja_id,
                'nama' => $pic->unitKerja->nama_unit,
                'kode' => $pic->unitKerja->kode_unit,
                'boleh_mengisi' => $canWrite && in_array((int) $pic->unit_kerja_id, $writableUnits, true),
            ]),
            'tindak_lanjut' => $item->tindakLanjuts->sortByDesc('id')->values()->map(fn ($entry) => [
                'id' => $entry->id,
                'unit' => $entry->unitKerja?->nama_unit,
                'isi' => $content->plain($entry->tindak_lanjut),
                'deliverables' => $content->plain($entry->deliverables),
                'tanggal' => $entry->created_at?->toDateString(),
                'ada_dokumen' => $this->documentExists($entry->dokumen),
            ]),
            'reviu' => $item->reviews->sortByDesc('id')->values()->map(fn ($entry) => [
                'id' => $entry->id,
                'isi' => $content->plain($entry->hasil_review),
                'deliverables' => $content->plain($entry->deliverables),
                'status' => $entry->status,
                'ada_dokumen' => $this->documentExists($entry->dokumen),
            ]),
        ]);
    }

    public function download(Request $request, int $butir, string $type, int $id): StreamedResponse
    {
        $item = $this->visible($request->user())->with('record')->findOrFail($butir);
        $path = match ($type) {
            'surat' => $item->record->dokumen,
            'memo' => $item->record->dokumen_memo,
            'tindak-lanjut' => $item->tindakLanjuts()->findOrFail($id)->dokumen,
            'reviu' => $item->reviews()->findOrFail($id)->dokumen,
        };
        abort_unless($this->documentExists($path), 404);

        $disk = Storage::disk('public');
        if (! ($disk instanceof FilesystemAdapter)) {
            abort(503, 'Penyimpanan lampiran Ragab belum tersedia.');
        }

        return $disk->download($path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    private function visible(User $user): Builder
    {
        abort_unless($user->canManageMonevSnpToken() && $user->canAccessRagabTindakLanjut(), 403);

        return RagabButir::query()->whereHas('record')->when(! $this->canManageRagab($user),
            fn (Builder $query) => $query->whereHas('butirPics', fn (Builder $pic) => $pic
                ->where('jenis_pic', 'unit')->whereIn('unit_kerja_id', $user->unitKerjaIds())));
    }

    private function canManageRagab(User $user): bool
    {
        return $user->canCreateRagabPerekaman();
    }

    private function item(RagabButir $item, SnpButirContent $content): array
    {
        $record = $item->record;

        return [
            'id' => $item->id,
            'kode' => $item->id_butir_ragab,
            'agenda' => $item->agenda_ragab,
            'keputusan' => $content->plain($item->keputusan_ragab),
            'status' => $item->statusTindakLanjutLabel(),
            'nomor_surat' => $record->nomor_surat,
            'perihal' => $record->perihal_surat,
            'tanggal_surat' => $record->tanggal_surat?->toDateString(),
            'jatuh_tempo' => $record->jth_tempo?->toDateString(),
            'ada_surat' => $this->documentExists($record->dokumen),
            'ada_memo' => $this->documentExists($record->dokumen_memo),
        ];
    }

    private function documentExists(?string $path): bool
    {
        return filled($path) && Storage::disk('public')->exists($path);
    }
}
