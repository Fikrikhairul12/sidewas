<?php

namespace App\Http\Controllers\Snp;

use App\Http\Controllers\Controller;
use App\Models\SnpButir;
use App\Models\SnpKompilasi;
use App\Models\SnpRecord;
use App\Models\SnpTanggapan;
use App\Models\SnpTindakLanjut;
use App\Models\User;
use App\Services\KompilasiTahapService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonevSnpController extends Controller
{
    public function account(Request $request): JsonResponse
    {
        return response()->json(['user_id' => $this->actor($request)->getKey()]);
    }

    public function store(Request $request, KompilasiTahapService $service, int $butir): JsonResponse
    {
        $user = $this->actor($request);
        abort_unless($user->canCreateSnpKompilasi(), 403);

        $data = $request->validate([
            'tahap_id' => ['required_if:tahap_kompilasi,tindak_lanjut', 'nullable', 'integer', 'min:1'],
            'putaran_id' => ['nullable', 'integer', 'min:1'],
            'tahap_kompilasi' => ['required', 'in:tanggapan,tindak_lanjut'],
            'hasil_kompilasi' => ['required', 'string'],
            'deliverables' => ['nullable', 'string'],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
        ]);

        $record = SnpButir::query()->findOrFail($butir);
        abort_if($record->record === null, 404);
        $compilation = $service->compile($record, $user, $data, $request);

        return response()->json(['id' => $compilation->getKey(), 'status' => $compilation->status], 201);
    }

    public function source(Request $request, string $type, int $id, string $document): StreamedResponse
    {
        $user = $this->actor($request);

        if ($type === 'surat') {
            abort_unless($user->canAccessSnpPerekaman(), 403);
            $record = SnpRecord::findOrFail($id);
            abort_unless($record->butirSnp()->whereHas('butirPics', fn ($query) => $query
                ->whereIn('unit_kerja_id', $user->unitKerjaIds())
                ->orWhereIn('komite_id', $user->komiteIds()))->exists(), 404);
            $path = $record->getAttribute($document);
        } else {
            abort_unless($user->canCreateSnpKompilasi(), 403);
            abort_unless($document === 'dokumen', 404);
            $model = $type === 'tanggapan' ? SnpTanggapan::class : SnpTindakLanjut::class;
            $input = $model::findOrFail($id);
            abort_unless($input->butir?->butirPics()->whereIn('unit_kerja_id', $user->unitKerjaIds())->exists(), 404);
            $path = $input->dokumen;
        }

        return $this->download('public', $path);
    }

    public function material(Request $request, int $id, int $material): StreamedResponse
    {
        return $this->compilation($request, $id, 'bahan', $material);
    }

    public function compilation(Request $request, int $id, string $document, ?int $material = null): StreamedResponse
    {
        $user = $this->actor($request);
        abort_unless($user->canAccessSnpKompilasi() || $user->canAccessSnpReview(), 403);

        $compilation = SnpKompilasi::findOrFail($id);
        abort_unless(
            ($user->canAccessSnpKompilasi() && (int) $compilation->created_by === (int) $user->getKey())
                || ($user->canAccessSnpReview() && $compilation->komite_id !== null
                    && in_array((int) $compilation->komite_id, array_map('intval', $user->komiteIds()), true)),
            404,
        );

        $attachment = match ($document) {
            'dokumen' => data_get($compilation->salinan_konteks, 'kompilasi.dokumen'),
            'surat' => data_get($compilation->salinan_konteks, 'surat.dokumen'),
            'memo' => data_get($compilation->salinan_konteks, 'surat.dokumen_memo'),
            'bahan' => data_get($compilation->bahan()->findOrFail($material)->salinan, 'dokumen'),
        };

        if ($document === 'dokumen' && $compilation->salinan_konteks === null) {
            return $this->download('public', $compilation->dokumen);
        }

        return $this->download('local', $attachment['path'] ?? null);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }

    private function download(string $disk, ?string $path): StreamedResponse
    {
        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);
        abort_unless($path && $storage->exists($path), 404);

        return $storage->download($path, null, ['Cache-Control' => 'private, no-store']);
    }
}
