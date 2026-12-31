<?php

namespace App\Http\Controllers\Snp;

use App\Enums\SuratStatus;
use App\Http\Controllers\Controller;
use App\Models\Direktorat;
use App\Models\Komite;
use App\Models\LogActivity;
use App\Models\SnpArsip;
use App\Models\SnpButir;
use App\Models\SnpButirPic;
use App\Models\SnpCluster;
use App\Models\SnpKompilasi;
use App\Models\SnpRecord;
use App\Models\SnpReview;
use App\Models\SnpSubCluster;
use App\Models\SnpTanggapan;
use App\Models\SnpTindakLanjut;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\ClusterSelection;
use App\Services\IsianUnitTahapService;
use App\Services\ReviuPutaranService;
use App\Services\SnpButirContent;
use App\Services\SnpButirWorkflow;
use App\Services\SnpLetterNumber;
use App\Services\SnpPerekamanList;
use App\Services\SnpPerekamanNotifications;
use App\Services\SnpPerekamanService;
use App\Services\SnpPermanentDeletion;
use App\Services\SnpWorkingDays;
use App\Services\SuratAwalStatusService;
use App\Services\SuratTanggalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PerekamanSnpController extends Controller
{
    public function __construct(
        private SnpPerekamanService $perekaman,
        private SnpPerekamanNotifications $notifications,
    ) {}

    public function index(Request $request, SnpPerekamanList $list)
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canAccessSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses ke halaman perekaman SNP.');
        }

        $statusService = new SuratAwalStatusService;
        $statusService->synchronizeModule('snp');
        $statusSuratOptions = $statusService->options('snp');

        $recordsQuery = SnpRecord::query()
            ->with([
                'cluster',
                'subCluster',
                'creator',
                'butirSnp.butirPics.unitKerja.direktorat',
                'butirSnp.butirPics.komite',
            ])
            ->withCount('butirSnp');
        if (IsianUnitTahapService::enabled('snp')) {
            $recordsQuery->with(['tahapAktif.riwayatTanggal', 'tahapanProses.riwayatTanggal']);
            app(SuratTanggalService::class)->applyFilter($recordsQuery, (string) $request->input('keterlambatan'));
        }

        if (SnpButirWorkflow::enabled()) {
            $recordsQuery->with(['butirSnp.tahapAktif.riwayatTanggal', 'butirSnp.keputusanPenutupan', 'butirSnp.reviews']);
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Status
        |--------------------------------------------------------------------------
        */
        if ($request->filled('status')) {
            $statusService->applyFilter($recordsQuery, $request->status);
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Tanggal Surat
        |--------------------------------------------------------------------------
        */
        if ($request->filled('tanggal_mulai')) {
            $recordsQuery->whereDate('tanggal_surat', '>=', $request->tanggal_mulai);
        }

        if ($request->filled('tanggal_selesai')) {
            $recordsQuery->whereDate('tanggal_surat', '<=', $request->tanggal_selesai);
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Cluster dan Sub Cluster
        |--------------------------------------------------------------------------
        */
        if ($request->filled('cluster_id')) {
            $recordsQuery->where('cluster_id', $request->cluster_id);
        }

        if ($request->filled('sub_cluster_id')) {
            $recordsQuery->where('sub_cluster_id', $request->sub_cluster_id);
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Kata Kunci
        |--------------------------------------------------------------------------
        | Cari dari id_snp, nomor surat, perihal surat, id_butir_snp, isi butir.
        */
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;

            $recordsQuery->where(function ($query) use ($keyword) {
                $query->where('id_snp', 'like', "%{$keyword}%")
                    ->orWhere('nomor_surat', 'like', "%{$keyword}%")
                    ->orWhere('perihal_surat', 'like', "%{$keyword}%")
                    ->orWhereHas('butirSnp', function ($butirQuery) use ($keyword) {
                        $butirQuery->where('id_butir_snp', 'like', "%{$keyword}%")
                            ->orWhere('butir_snp', 'like', "%{$keyword}%");
                    });
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Direktorat Penanggung Jawab / PIC Utama
        |--------------------------------------------------------------------------
        */
        if ($request->filled('direktorat_id')) {
            $unitKerjaIds = UnitKerja::where('direktorat_id', $request->direktorat_id)
                ->pluck('id')
                ->toArray();

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($unitKerjaIds) {
                $query->where('jenis_pic', 'utama')
                    ->whereIn('unit_kerja_id', $unitKerjaIds);
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Unit Kerja Utama
        |--------------------------------------------------------------------------
        */
        if ($request->filled('unit_kerja_utama_id')) {
            $unitKerjaUtamaId = $request->unit_kerja_utama_id;

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($unitKerjaUtamaId) {
                $query->where('jenis_pic', 'utama')
                    ->where('unit_kerja_id', $unitKerjaUtamaId);
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Filter PIC Pendukung
        |--------------------------------------------------------------------------
        */
        if ($request->filled('unit_kerja_pendukung_id')) {
            $unitKerjaPendukungId = $request->unit_kerja_pendukung_id;

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($unitKerjaPendukungId) {
                $query->where('jenis_pic', 'pendukung')
                    ->where('unit_kerja_id', $unitKerjaPendukungId);
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Filter Komite
        |--------------------------------------------------------------------------
        */
        if ($request->filled('komite_id')) {
            $komiteId = $request->komite_id;

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($komiteId) {
                $query->where('jenis_pic', 'komite')
                    ->where('komite_id', $komiteId);
            });
        }

        $arsipTersedia = $list->arsipTersedia();
        $records = $list->paginate($recordsQuery, $request, $arsipTersedia);
        $records->appends('per_page', $records->perPage());
        $archiveDetails = $list->detailArsip($records->getCollection()->whereInstanceOf(SnpArsip::class));
        $notificationHistory = $this->notifications->historyFor($user, $records->getCollection()->whereInstanceOf(SnpRecord::class));

        $clusters = SnpCluster::with('subClusters')
            ->orderBy('nama_cluster')
            ->get();

        $direktorats = Direktorat::active()->with(['unitKerja' => fn ($query) => $query->active()])
            ->orderBy('nama_direktorat')
            ->get();

        $unitKerjas = UnitKerja::active()->with('direktorat')
            ->orderBy('nama_unit')
            ->get();

        $komites = Komite::orderBy('nama_komite')->get();

        $statistik = $statusService->statistics('snp');
        $archiveCount = $arsipTersedia ? SnpArsip::query()->count() : 0;
        $statistik['total'] += $archiveCount;

        return view('layouts.snp.perekaman', compact(
            'records',
            'archiveDetails',
            'notificationHistory',
            'archiveCount',
            'clusters',
            'direktorats',
            'unitKerjas',
            'komites',
            'statistik',
            'statusSuratOptions'
        ));
    }

    public function storeRecord(Request $request): RedirectResponse
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canCreateSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses untuk menambah perekaman SNP.');
        }

        $record = $this->perekaman->create($request, $user);
        $response = redirect()->route('snp.perekaman')->with('success', 'Perekaman surat SNP berhasil disimpan.');
        if ($request->boolean('kirim_notifikasi')) {
            $response->with('perekaman_notifikasi', $this->notifications->send($record));
        }

        return $response;
    }

    public function previewDeadline(Request $request, SnpWorkingDays $workingDays): JsonResponse
    {
        abort_unless($request->user()?->canCreateSnpPerekaman(), 403);
        $date = $request->validate(['tanggal_surat' => ['required', 'date_format:Y-m-d']])['tanggal_surat'];

        return response()->json([
            'deadline' => $workingDays->initialDeadline($date)->locale('id')->translatedFormat('l, j F Y').' pukul 23.59 WIB',
        ]);
    }

    public function notificationEmailOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()?->canCreateSnpPerekaman(), 403);

        return response()->json(User::query()->where('status', 'active')->whereNotNull('email_verified_at')
            ->orderBy('name')->get(['name', 'email']))->header('Cache-Control', 'private, no-store');
    }

    public function retryNotifications(Request $request, SnpRecord $record): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->canCreateSnpPerekaman() && ($user->isSuperAdmin() || (int) $record->created_by === $user->id), 403);

        return redirect()->route('snp.perekaman', ['keyword' => $record->nomor_surat])
            ->with('perekaman_notifikasi', $this->notifications->send($record));
    }

    public function checkLetterNumber(Request $request, SnpLetterNumber $letterNumber): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canCreateSnpPerekaman() || $user->canManageSnpArchive(), 403);

        $validated = $request->validate([
            'nomor_surat' => ['required', 'string', 'max:255'],
            'arsip' => ['nullable', 'uuid'],
        ]);
        $archive = null;
        if (! empty($validated['arsip'])) {
            abort_unless($user->canManageSnpArchive(), 403);
            $archive = SnpArsip::query()->where('uuid', $validated['arsip'])->firstOrFail();
        }

        return response()->json(['message' => $letterNumber->conflict($validated['nomor_surat'], $archive)]);
    }

    public function storeButir(Request $request, SnpRecord $record)
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canCreateSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses untuk menambah perekaman SNP.');
        }
        abort_if($record->isWorkflowClosed(), 422, 'Surat sudah Close. Butir dan penugasan tidak dapat ditambah.');

        if ($record->isButirAdditionLocked()) {
            return back()
                ->withInput()
                ->withErrors([
                    'butir_snp' => 'Butir tidak dapat ditambah karena satu-satunya butir pada surat ini sudah selesai tuntas.',
                ]);
        }

        $validated = $request->validate([
            'butir_snp' => ['required', 'string', 'max:500000'],

            'unit_kerja_utama_id' => ['required', 'integer', 'exists:mysql.tb_unit_kerja,id,status,active'],

            'unit_kerja_pendukung_id' => ['nullable', 'array'],
            'unit_kerja_pendukung_id.*' => ['nullable', 'integer', 'exists:mysql.tb_unit_kerja,id,status,active'],

            'komite_id' => ['required', 'integer'],
        ]);

        $validated['butir_snp'] = app(SnpButirContent::class)->normalize($validated['butir_snp'], (int) $record->id);

        DB::connection('mysql_snp')->transaction(function () use ($request, $validated, $record) {
            $record = $record->lockForWorkflowMutation();
            $butir = SnpButir::create([
                'id_snp' => $record->id_snp,
                'butir_snp' => $validated['butir_snp'],
                'status' => 'terbit',
            ]);

            SnpButirPic::create([
                'id_butir_snp' => $butir->id_butir_snp,
                'unit_kerja_id' => $validated['unit_kerja_utama_id'],
                'komite_id' => null,
                'jenis_pic' => 'utama',
            ]);

            foreach (($validated['unit_kerja_pendukung_id'] ?? []) as $unitKerjaPendukungId) {
                if (! empty($unitKerjaPendukungId)) {
                    SnpButirPic::create([
                        'id_butir_snp' => $butir->id_butir_snp,
                        'unit_kerja_id' => $unitKerjaPendukungId,
                        'komite_id' => null,
                        'jenis_pic' => 'pendukung',
                    ]);
                }
            }

            SnpButirPic::create([
                'id_butir_snp' => $butir->id_butir_snp,
                'unit_kerja_id' => null,
                'komite_id' => $validated['komite_id'],
                'jenis_pic' => 'komite',
            ]);

            $record->refresh()->syncStatusFromButir(Auth::id());

            LogActivity::create([
                'user_id' => Auth::id(),
                'type_code' => 'snp',
                'database_name' => 'sidewas_snp',
                'table_name' => 'tb_butir_snp',
                'record_key' => $butir->id_butir_snp,
                'action' => 'create',
                'description' => 'User menambahkan butir SNP pada surat '.$record->id_snp.'.',
                'old_values' => null,
                'new_values' => [
                    'record' => $record->fresh()->toArray(),
                    'butir' => $butir->toArray(),
                    'input' => $request->except('_token'),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        return redirect()
            ->route('snp.perekaman')
            ->with('success', 'Butir SNP berhasil ditambahkan.');
    }

    public function update(Request $request, SnpRecord $record): RedirectResponse
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canCreateSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses untuk mengedit perekaman SNP.');
        }
        abort_if($record->isWorkflowClosed(), 422, 'Surat sudah Close. Perekaman dan penugasan tidak dapat diubah.');

        $validated = $request->validate([
            'tanggal_surat' => ['required', 'date'],
            'periode_dewas' => ['nullable', Rule::in(array_keys(SnpRecord::PERIODE_DEWAS))],
            'perihal_surat' => ['required', 'string'],
            'cluster_id' => ['required', 'integer', 'exists:mysql_snp.tb_cluster,id', new ClusterSelection('snp', $record)],
            'sub_cluster_id' => ['required', 'integer', 'exists:mysql_snp.tb_sub_cluster,id', new ClusterSelection('snp', $record)],
            'status' => ['nullable', 'string', Rule::in([...array_keys(SuratStatus::options()), 'dalam_proses', 'tuntas'])],

            'butir_id' => ['required', 'integer', 'exists:mysql_snp.tb_butir_snp,id'],
            'butir_snp' => ['required', 'string', 'max:500000'],
            'butir_status' => [Rule::excludeIf(ReviuPutaranService::enabled('snp')), 'required', 'string', 'in:terbit,dalam_proses,diusulkan_tuntas,selesai_tuntas'],
            'unit_kerja_utama_id' => ['required', 'integer', 'exists:mysql.tb_unit_kerja,id,status,active'],
            'unit_kerja_pendukung_id' => ['nullable', 'array'],
            'unit_kerja_pendukung_id.*' => ['nullable', 'integer', 'exists:mysql.tb_unit_kerja,id,status,active'],
            'komite_id' => ['required', 'integer', 'exists:mysql.tb_komite,id'],

            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
            'dokumen_memo' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
        ]);

        $subClusterBelongsToCluster = SnpSubCluster::where('id', $validated['sub_cluster_id'])
            ->where('cluster_id', $validated['cluster_id'])
            ->exists();

        if (! $subClusterBelongsToCluster) {
            return back()
                ->withInput()
                ->withErrors([
                    'sub_cluster_id' => 'Sub-cluster tidak sesuai dengan cluster yang dipilih.',
                ]);
        }

        $butir = $record->butirSnp()
            ->where('id', $validated['butir_id'])
            ->firstOrFail();
        abort_if(SnpButirWorkflow::enabled() && $butir->closed_review_id !== null, 422, 'Butir sudah ditutup. Perekaman butir dan penugasan disimpan sebagai riwayat.');

        if (! $user->isSuperAdmin() && $this->perekaman->hasPendingRequest($record)) {
            return redirect()
                ->route('snp.perekaman')
                ->with('error', 'Pengajuan untuk data ini masih menunggu proses approval.');
        }

        $validated['butir_snp'] = app(SnpButirContent::class)->normalize($validated['butir_snp'], (int) $record->id);
        $payload = $this->buildSnpPerekamanUpdatePayload($request, $validated, $butir);

        if ($user->isSuperAdmin()) {
            $this->applySnpPerekamanUpdate($record, $payload, $user, $request);

            return redirect()
                ->route('snp.perekaman')
                ->with('success', 'Perekaman SNP berhasil diperbarui.');
        }

        $submission = null;
        try {
            $submission = $this->perekaman->requestUpdate($record, $user, $request, $payload);
        } finally {
            if ($submission === null && $payload['files'] !== []) {
                Storage::disk('public')->delete(array_filter(array_column($payload['files'], 'path')));
            }
        }

        if ($submission === null) {
            return redirect()
                ->route('snp.perekaman')
                ->with('error', 'Pengajuan untuk data ini masih menunggu proses approval.');
        }

        return redirect()
            ->route('snp.perekaman')
            ->with('success', 'Pengajuan edit berhasil dikirim.');
    }

    private function buildSnpPerekamanUpdatePayload(Request $request, array $validated, SnpButir $butir): array
    {
        $payload = [
            'record' => [
                'tanggal_surat' => $validated['tanggal_surat'],
                ...Arr::only($validated, ['periode_dewas']),
                'perihal_surat' => $validated['perihal_surat'],
                'cluster_id' => (int) $validated['cluster_id'],
                'sub_cluster_id' => (int) $validated['sub_cluster_id'],
            ],
            'butir' => [
                'id' => (int) $butir->id,
                'id_butir_snp' => $butir->id_butir_snp,
                'butir_snp' => $validated['butir_snp'],
                'status' => ReviuPutaranService::enabled('snp') ? $butir->status : $validated['butir_status'],
                'unit_kerja_utama_id' => (int) $validated['unit_kerja_utama_id'],
                'unit_kerja_pendukung_ids' => collect($validated['unit_kerja_pendukung_id'] ?? [])
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all(),
                'komite_id' => (int) $validated['komite_id'],
            ],
            'files' => [],
        ];

        if ($request->hasFile('dokumen')) {
            $payload['files']['dokumen'] = [
                'path' => $request->file('dokumen')->store('dokumen/pending-edit-snp', 'public'),
                'original_name' => $request->file('dokumen')->getClientOriginalName(),
            ];
        }

        if ($request->hasFile('dokumen_memo')) {
            $payload['files']['dokumen_memo'] = [
                'path' => $request->file('dokumen_memo')->store('dokumen/pending-edit-snp', 'public'),
                'original_name' => $request->file('dokumen_memo')->getClientOriginalName(),
            ];
        }

        return $payload;
    }

    public function applySnpPerekamanUpdate(SnpRecord $record, array $payload, User $user, Request $request): void
    {
        if (! empty($payload['butir']['id'])) {
            $payload['butir']['butir_snp'] = app(SnpButirContent::class)->normalize($payload['butir']['butir_snp'], (int) $record->id);
        }
        DB::connection('mysql_snp')->transaction(function () use ($record, $payload, $user, $request) {
            $record = $record->lockForWorkflowMutation();
            $this->perekaman->validateClusterChange($record, $payload['record'] ?? []);
            $oldValues = $record->load([
                'cluster',
                'subCluster',
                'butirSnp.butirPics.unitKerja',
                'butirSnp.butirPics.komite',
            ])->toArray();

            $recordPayload = $payload['record'] ?? [];
            $butirPayload = $payload['butir'] ?? [];
            $filePayload = $payload['files'] ?? [];
            $butir = empty($butirPayload['id']) ? null : $record->butirSnp()->findOrFail((int) $butirPayload['id']);
            abort_if(SnpButirWorkflow::enabled() && $butir?->closed_review_id !== null, 422, 'Butir sudah ditutup. Perekaman butir dan penugasan disimpan sebagai riwayat.');

            $recordUpdates = [
                'tanggal_surat' => $recordPayload['tanggal_surat'] ?? $record->tanggal_surat,
                ...Arr::only($recordPayload, ['periode_dewas']),
                'perihal_surat' => $recordPayload['perihal_surat'] ?? $record->perihal_surat,
                'cluster_id' => $recordPayload['cluster_id'] ?? $record->cluster_id,
                'sub_cluster_id' => $recordPayload['sub_cluster_id'] ?? $record->sub_cluster_id,
                'updated_by' => $user->id,
            ];

            if (! IsianUnitTahapService::enabled('snp') && ! empty($recordUpdates['tanggal_surat'])) {
                $recordUpdates['jth_tempo'] = $record->tenggat_tanggapan_awal ?? SnpRecord::hitungJatuhTempo($recordUpdates['tanggal_surat']);
            }

            foreach (['dokumen', 'dokumen_memo'] as $fileField) {
                if (! empty($filePayload[$fileField]['path'])) {
                    if ($record->{$fileField} && Storage::disk('public')->exists($record->{$fileField})) {
                        Storage::disk('public')->delete($record->{$fileField});
                    }

                    $recordUpdates[$fileField] = $filePayload[$fileField]['path'];
                }
            }

            $record->update($recordUpdates);

            if ($butir !== null) {
                $butir->update([
                    'butir_snp' => $butirPayload['butir_snp'],
                    'status' => $butirPayload['status'],
                    'updated_by' => $user->id,
                ]);

                $butir->butirPics()->delete();

                SnpButirPic::create([
                    'id_butir_snp' => $butir->id_butir_snp,
                    'unit_kerja_id' => (int) $butirPayload['unit_kerja_utama_id'],
                    'komite_id' => null,
                    'jenis_pic' => 'utama',
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);

                foreach (($butirPayload['unit_kerja_pendukung_ids'] ?? []) as $unitKerjaPendukungId) {
                    if ((int) $unitKerjaPendukungId === (int) $butirPayload['unit_kerja_utama_id']) {
                        continue;
                    }

                    SnpButirPic::create([
                        'id_butir_snp' => $butir->id_butir_snp,
                        'unit_kerja_id' => (int) $unitKerjaPendukungId,
                        'komite_id' => null,
                        'jenis_pic' => 'pendukung',
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);
                }

                SnpButirPic::create([
                    'id_butir_snp' => $butir->id_butir_snp,
                    'unit_kerja_id' => null,
                    'komite_id' => (int) $butirPayload['komite_id'],
                    'jenis_pic' => 'komite',
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
            }

            LogActivity::create([
                'user_id' => $user->id,
                'type_code' => 'snp',
                'database_name' => 'sidewas_snp',
                'table_name' => 'tb_record',
                'record_key' => $record->id_snp,
                'action' => 'update',
                'description' => 'User memperbarui perekaman SNP.',
                'old_values' => $oldValues,
                'new_values' => $record->fresh([
                    'cluster',
                    'subCluster',
                    'butirSnp.butirPics.unitKerja',
                    'butirSnp.butirPics.komite',
                ])->toArray(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });
    }

    public function deletePermanently(Request $request, SnpRecord $record, SnpPermanentDeletion $deletion): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->isSuperAdmin(), 403);

        $data = $request->validate([
            'konfirmasi_nomor_surat' => ['required', 'string', 'max:255'],
            'alasan' => ['required', 'string', 'max:1000'],
        ], [
            'konfirmasi_nomor_surat.required' => 'Ketik nomor surat atau ID SNP yang ditampilkan.',
            'alasan.required' => 'Masukkan alasan penghapusan permanen.',
        ]);

        $completed = $deletion->delete($record, $user, $request, $data['konfirmasi_nomor_surat'], $data['alasan']);

        return redirect()->route('snp.perekaman')->with(
            $completed ? 'success' : 'error',
            $completed ? 'Surat SNP dan data terkait berhasil dihapus permanen.' : 'Surat SNP sudah dihapus. Pembersihan lampiran dan pengajuan masih diproses.'
        );
    }

    public function requestDelete(Request $request, SnpRecord $record): RedirectResponse
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canRequestDeleteSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus perekaman SNP.');
        }
        abort_if($record->isWorkflowClosed(), 422, 'Surat sudah Close dan harus tetap tersimpan sebagai riwayat.');

        // Super admin langsung hapus
        if ($user->isSuperAdmin()) {
            DB::connection('mysql_snp')->transaction(function () use ($request, $record, $user) {
                $record = $record->lockForWorkflowMutation();
                $record->assertCanDeleteWorkflow();
                $oldData = $record->load([
                    'butirSnp.butirPics',
                    'cluster',
                    'subCluster',
                ])->toArray();

                $recordKey = $record->id_snp;

                if ($record->dokumen && Storage::disk('public')->exists($record->dokumen)) {
                    Storage::disk('public')->delete($record->dokumen);
                }

                if ($record->dokumen_memo && Storage::disk('public')->exists($record->dokumen_memo)) {
                    Storage::disk('public')->delete($record->dokumen_memo);
                }

                $record->load([
                    'butirSnp.butirPics',
                ]);

                $butirIds = $record->butirSnp
                    ->pluck('id_butir_snp')
                    ->filter()
                    ->values()
                    ->toArray();

                if (! empty($butirIds)) {
                    $tanggapans = SnpTanggapan::whereIn('id_butir_snp', $butirIds)->get();

                    foreach ($tanggapans as $tanggapan) {
                        if ($tanggapan->dokumen && Storage::disk('public')->exists($tanggapan->dokumen)) {
                            Storage::disk('public')->delete($tanggapan->dokumen);
                        }
                    }

                    $tindakLanjuts = SnpTindakLanjut::whereIn('id_butir_snp', $butirIds)->get();

                    foreach ($tindakLanjuts as $tl) {
                        if ($tl->dokumen && Storage::disk('public')->exists($tl->dokumen)) {
                            Storage::disk('public')->delete($tl->dokumen);
                        }
                    }

                    $reviews = SnpReview::whereIn('id_butir_snp', $butirIds)->get();

                    foreach ($reviews as $review) {
                        if ($review->dokumen && Storage::disk('public')->exists($review->dokumen)) {
                            Storage::disk('public')->delete($review->dokumen);
                        }

                        if ($review->dokumen_memo && Storage::disk('public')->exists($review->dokumen_memo)) {
                            Storage::disk('public')->delete($review->dokumen_memo);
                        }
                    }

                    $kompilasis = SnpKompilasi::whereIn('id_butir_snp', $butirIds)->get();

                    foreach ($kompilasis as $kompilasi) {
                        if ($kompilasi->dokumen && Storage::disk('public')->exists($kompilasi->dokumen)) {
                            Storage::disk('public')->delete($kompilasi->dokumen);
                        }
                    }

                    SnpReview::whereIn('id_butir_snp', $butirIds)->delete();
                    SnpKompilasi::whereIn('id_butir_snp', $butirIds)->delete();
                    SnpTindakLanjut::whereIn('id_butir_snp', $butirIds)->delete();
                    SnpTanggapan::whereIn('id_butir_snp', $butirIds)->delete();

                    foreach ($record->butirSnp as $butir) {
                        $butir->butirPics()->delete();
                    }

                    $record->butirSnp()->delete();
                }

                $record->delete();

                LogActivity::create([
                    'user_id' => $user->id,
                    'type_code' => 'snp',
                    'database_name' => 'sidewas_snp',
                    'table_name' => 'tb_record',
                    'record_key' => $recordKey,
                    'action' => 'delete',
                    'description' => 'Super Admin menghapus perekaman SNP secara langsung.',
                    'old_values' => $oldData,
                    'new_values' => null,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            });

            return redirect()
                ->route('snp.perekaman')
                ->with('success', 'Perekaman SNP berhasil dihapus.');
        }

        $submission = $this->perekaman->requestDelete($record, $user, $request, $request->input('reason'));

        if ($submission === null) {
            return redirect()
                ->route('snp.perekaman')
                ->with('error', 'Pengajuan hapus untuk data ini masih menunggu proses approval.');
        }

        return redirect()
            ->route('snp.perekaman')
            ->with('success', 'Pengajuan hapus berhasil dikirim.');
    }

    public function downloadDokumen(SnpRecord $record)
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canAccessSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses untuk mengunduh dokumen.');
        }

        if (! $record->dokumen) {
            abort(404, 'Dokumen tidak ditemukan.');
        }

        $filePath = storage_path('app/public/'.$record->dokumen);

        if (! file_exists($filePath)) {
            abort(404, 'File tidak ditemukan di storage.');
        }

        return response()->download($filePath);
    }

    public function downloadDokumenMemo(SnpRecord $record)
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canAccessSnpPerekaman()) {
            abort(403, 'Anda tidak memiliki akses untuk mengunduh dokumen memo.');
        }

        if (! $record->dokumen_memo) {
            abort(404, 'Dokumen memo tidak ditemukan.');
        }

        $filePath = storage_path('app/public/'.$record->dokumen_memo);

        if (! file_exists($filePath)) {
            abort(404, 'File tidak ditemukan di storage.');
        }

        return response()->download($filePath);
    }
}
