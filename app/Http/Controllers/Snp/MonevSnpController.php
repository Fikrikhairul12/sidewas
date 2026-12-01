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
    public function store(Request $request, KompilasiTahapService $service, int $butir): JsonResponse
    {
        $user = $this->actor($request);
        abort_unless($user->canCreateSnpKompilasi(), 403);

        $data = $request->validate([
            'tahap_id' => ['required', 'integer', 'min:1'],
            'putaran_id' => ['nullable', 'integer', 'min:1'],
            'tahap_kompilasi' => ['required', 'in:tanggapan,tindak_lanjut'],
            'hasil_kompilasi' => ['required', 'string'],
            'deliverables' => ['nullable', 'string'],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
        ]);

        $record = SnpButir::query()->findOrFail($butir);
        $this->authorizeRecord($request, $record->record?->getKey());
        $compilation = $service->compile($record, $user, $data, $request);

        return response()->json(['id' => $compilation->getKey(), 'status' => $compilation->status], 201);
    }

    public function source(Request $request, string $type, int $id, string $document): StreamedResponse
    {
        $user = $this->actor($request);

        if ($type === 'surat') {
            abort_unless($user->canAccessSnpPerekaman(), 403);
            $this->authorizeRecord($request, $id);
            $path = SnpRecord::findOrFail($id)->getAttribute($document);
        } else {
            abort_unless($user->canCreateSnpKompilasi(), 403);
            abort_unless($document === 'dokumen', 404);
            $model = $type === 'tanggapan' ? SnpTanggapan::class : SnpTindakLanjut::class;
            $input = $model::findOrFail($id);
            $this->authorizeRecord($request, $input->butir?->record?->getKey());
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
        $this->authorizeRecord($request, $compilation->butir?->record?->getKey());
        abort_unless($user->canAccessSnpKompilasi()
            || ($user->canAccessSnpReview() && $compilation->komite_id !== null
                && in_array((int) $compilation->komite_id, array_map('intval', $user->komiteIds()), true)), 403);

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
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1, 401);

        $actors = config('services.monev_snp.token_hashes');
        $grant = is_array($actors) ? ($actors[hash('sha256', $token)] ?? null) : null;
        $userId = $grant['user_id'] ?? null;
        abort_unless(is_int($userId) && $userId > 0 && is_array($grant['record_ids'] ?? null) && $grant['record_ids'] !== [], 401);

        $user = User::query()->where('status', 'active')->find($userId);
        abort_unless($user instanceof User, 401);
        $request->attributes->set('monev_snp_record_ids', $grant['record_ids']);

        return $user;
    }

    private function authorizeRecord(Request $request, ?int $recordId): void
    {
        abort_unless($recordId !== null
            && in_array($recordId, $request->attributes->get('monev_snp_record_ids', []), true), 404);
    }

    private function download(string $disk, ?string $path): StreamedResponse
    {
        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);
        abort_unless($path && $storage->exists($path), 404);

        return $storage->download($path, null, ['Cache-Control' => 'private, no-store']);
    }
}
