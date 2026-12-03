<?php

namespace App\Http\Controllers\Snp;

use App\Enums\ReviuStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SimpanArsipSnpRequest;
use App\Models\Direktorat;
use App\Models\Komite;
use App\Models\SnpArsip;
use App\Models\SnpCluster;
use App\Models\SnpRecord;
use App\Models\SnpSubCluster;
use App\Models\UnitKerja;
use App\Services\SnpArsipService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArsipSnpController extends Controller
{
    public function __construct(private SnpArsipService $service) {}

    public function index(Request $request): View
    {
        $keyword = $request->string('keyword')->trim()->toString();
        $arsip = SnpArsip::query()
            ->when($keyword !== '', fn ($query) => $query->where(function ($query) use ($keyword): void {
                $query->where('nomor_surat', 'like', '%'.$keyword.'%')->orWhere('perihal_surat', 'like', '%'.$keyword.'%');
            }))
            ->latest('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('layouts.snp.arsip.index', compact('arsip', 'keyword'));
    }

    public function create(Request $request): View
    {
        return $this->form($this->service->bukaDraf($request));
    }

    public function edit(SnpArsip $arsip): View
    {
        return $this->form($arsip->uuid, $arsip);
    }

    public function store(SimpanArsipSnpRequest $request): JsonResponse
    {
        $data = $request->validated();
        abort_unless($this->service->drafMilikPengguna($request, $data['uuid']), 404);
        $arsip = $this->service->simpan($data, $request->user());
        $request->session()->forget('snp_arsip_draf.'.$arsip->uuid);

        return $this->saved($request, 'Arsip SNP berhasil disimpan.', 201);
    }

    public function update(SimpanArsipSnpRequest $request, SnpArsip $arsip): JsonResponse
    {
        abort_unless($request->validated('uuid') === $arsip->uuid, 404);
        $this->service->simpan($request->validated(), $request->user(), $arsip);

        return $this->saved($request, 'Perubahan arsip SNP berhasil disimpan.');
    }

    public function upload(Request $request, string $archiveKey, string $jenis): JsonResponse
    {
        abort_unless($this->service->bolehAksesBerkas($request, $archiveKey), 404);
        if ($jenis === 'gambar') {
            $validated = $request->validate([
                'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
            ]);

            return response()->json(['url' => $this->service->unggahGambar($archiveKey, $validated['image'])], 201);
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
        ], [], ['file' => 'dokumen']);

        return response()->json($this->service->unggahDokumen($archiveKey, $validated['file']), 201);
    }

    public function gambar(Request $request, string $archiveKey, string $filename): StreamedResponse
    {
        abort_unless($this->service->bolehAksesBerkas($request, $archiveKey), 404);
        $path = 'snp-arsip/'.$archiveKey.'/gambar/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => str_ends_with($filename, '.png') ? 'image/png' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function dokumen(SnpArsip $arsip, string $slot): StreamedResponse
    {
        $document = $arsip->berkas[$slot] ?? null;
        abort_unless($document && Storage::disk('local')->exists($document['path']), 404);

        return Storage::disk('local')->download($document['path'], $document['nama'], [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function form(string $uuid, ?SnpArsip $arsip = null): View
    {
        $history = $arsip?->getConnection()->table('tb_arsip_snp_riwayat')->where('arsip_id', $arsip->id)
            ->latest('versi')->limit(10)->get(['versi', 'nama_pengubah', 'created_at']) ?? collect();
        $catalogue = [
            'clusters' => SnpCluster::query()->orderBy('nama_cluster')->get(['id', 'nama_cluster', 'status']),
            'subClusters' => SnpSubCluster::query()->orderBy('nama_sub_cluster')->get(['id', 'cluster_id', 'nama_sub_cluster', 'status']),
            'direktorat' => Direktorat::query()->orderBy('nama_direktorat')->get(['id', 'nama_direktorat', 'status']),
            'unit' => UnitKerja::query()->orderBy('nama_unit')->get(['id', 'direktorat_id', 'nama_unit', 'status']),
            'komite' => Komite::query()->orderBy('nama_komite')->get(['id', 'nama_komite']),
        ];

        return view('layouts.snp.arsip.form', [
            'arsip' => $arsip,
            'formData' => $this->service->formData($uuid, $arsip),
            'catalogue' => $catalogue,
            'history' => $history,
            'periods' => SnpRecord::PERIODE_DEWAS,
            'decisions' => ReviuStatus::options(),
            'uploadDocumentUrl' => route('snp.arsip.upload', ['archiveKey' => $uuid, 'jenis' => 'dokumen']),
            'uploadImageUrl' => route('snp.arsip.upload', ['archiveKey' => $uuid, 'jenis' => 'gambar']),
        ]);
    }

    private function saved(Request $request, string $message, int $status = 200): JsonResponse
    {
        $request->session()->flash('success', $message);

        return response()->json(['redirect' => route('snp.arsip.index')], $status);
    }
}
