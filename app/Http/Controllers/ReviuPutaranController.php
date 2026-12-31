<?php

namespace App\Http\Controllers;

use App\Enums\ReviuStatus;
use App\Http\Requests\SnpCorrespondenceFields;
use App\Models\Direktorat;
use App\Models\DjsnButir;
use App\Models\DjsnCluster;
use App\Models\DjsnKompilasi;
use App\Models\DjsnReview;
use App\Models\Komite;
use App\Models\SnpButir;
use App\Models\SnpCluster;
use App\Models\SnpKompilasi;
use App\Models\SnpReview;
use App\Models\UnitKerja;
use App\Services\IsianUnitTahapService;
use App\Services\KompilasiTahapService;
use App\Services\ReviuBahanPreviewService;
use App\Services\ReviuPutaranService;
use App\Services\SnpButirWorkflow;
use App\Services\SnpSuratIndex;
use App\Services\SuratAwalStatusService;
use App\Services\SuratTanggalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReviuPutaranController extends Controller
{
    public function __construct(private ReviuPutaranService $workflow, private ReviuBahanPreviewService $preview) {}

    public function kompilasiIndex(Request $request, string $module = 'djsn'): View|JsonResponse
    {
        abort_unless(ReviuPutaranService::enabled($module), 404);
        $permission = 'canAccess'.ucfirst($module).'Kompilasi';
        abort_unless($request->user()?->{$permission}(), 403);

        $grouped = $module === 'snp';
        $perButir = $grouped && SnpButirWorkflow::enabled();
        $revision = IsianUnitTahapService::enabled($module);
        if ($revision && ! $perButir) {
            app(SuratAwalStatusService::class)->synchronizeModule($module);
        }

        $class = $this->workflow->butirClass($module);
        $query = $class::query()->whereHas('record');
        if ($perButir) {
            $query->where('status', '!=', 'draft');
        }
        $this->filters($query, $request, $module, false);
        if ($request->filled('status')) {
            $hasSubmitted = match (true) {
                $perButir => fn (Builder $q) => $q->whereColumn('tb_butir_snp.tahap_aktif_id', 'tb_kompilasi.tahap_id')->where('status', 'dalam_proses_reviu_dewas'),
                IsianUnitTahapService::enabled($module) => fn (Builder $q) => $q->whereHas('tahapProses.surat', fn (Builder $record) => $record->whereColumn('tb_record.tahap_aktif_id', 'tb_kompilasi.tahap_id'))
                    ->where('status', 'dalam_proses_reviu_dewas'),
                default => fn (Builder $q) => $q->padaPutaranAktif()->where('tahap_kompilasi', 'tanggapan')->where('status', 'dalam_proses_reviu_dewas'),
            };
            if ($perButir) {
                $query->whereNull('closed_review_id');
            }
            match ($request->status) {
                'belum_dikompilasi' => $query->whereDoesntHave('kompilasis', $hasSubmitted),
                'dalam_proses_reviu_dewas' => $query->whereHas('kompilasis', $hasSubmitted),
                default => $query->whereRaw('0 = 1'),
            };
        }

        $recordIds = $this->detailRecordIds($request, $perButir);
        $deferred = $perButir && $recordIds === null && ! $request->filled('keyword');
        if ($deferred) {
            $query->select(['id', 'id_snp', 'id_butir_snp', 'tahap_aktif_id'])->with([
                'record:id,id_snp,nomor_surat,perihal_surat,tanggal_surat,status',
                'tahapAktif:id,record_id,butir_snp_id', 'kompilasis:id,id_butir_snp,tahap_id,status',
            ]);
        } else {
            $query->with(['record.putaran', 'butirPics.unitKerja', 'kompilasis', 'reviews']);
            $query->with($revision
                ? ['record.tahapanProses', 'record.tahapAktif', 'tanggapanUnit.unitKerja', 'tanggapanUnit.creator', 'tindakLanjuts.unitKerja', 'tindakLanjuts.creator']
                : ['tanggapanAktif.unitKerja', 'tanggapanAktif.creator']);
            if ($perButir) {
                $query->with(['tahapAktif.riwayatTanggal', 'keputusanPenutupan']);
            }
        }

        $snapshotWorkflow = app(KompilasiTahapService::class);
        $data = [
            'module' => $module, 'grouped' => $grouped, 'revision' => $revision, 'workflow' => $this->workflow,
            'snapshotWorkflow' => $snapshotWorkflow, 'materialPreview' => $this->preview,
            'compilationFor' => fn (SnpButir|DjsnButir $butir): ?Model => $revision
                ? $snapshotWorkflow->compilation($butir)
                : $this->workflow->current($butir->kompilasis, $butir)->firstWhere('tahap_kompilasi', 'tanggapan'),
            'statusOptions' => ['belum_dikompilasi' => 'Belum Dikompilasi', 'dalam_proses_reviu_dewas' => 'Dalam Proses Reviu Dewas'],
        ];
        if ($recordIds !== null) {
            return $this->suratDetails($query, $recordIds, 'kompilasi-putaran-table', $data);
        }

        $butirs = $grouped ? app(SnpSuratIndex::class)->paginate($query, $request) : $query->latest('id')->paginate(2)->withQueryString();
        $previewBahan = [];
        if (! $perButir) {
            $visibleButirs = $grouped ? SnpSuratIndex::items($butirs) : $butirs->getCollection();
            $previewBahan = $visibleButirs->mapWithKeys(fn ($butir): array => [$butir->id => $this->preview->forCompilation($butir, $request->user())])->all();
        }

        return view('layouts.partials.kompilasi-putaran', $this->viewData($module) + $data + [
            'butirs' => $butirs, 'deferred' => $deferred, 'previewBahan' => $previewBahan,
        ]);
    }

    /** @return list<int>|null */
    private function detailRecordIds(Request $request, bool $perButir): ?array
    {
        if (! $request->has('rincian_surat')) {
            return null;
        }

        abort_unless($perButir, 404);

        return $request->validate([
            'rincian_surat' => ['required', 'list', 'min:1', 'max:'.max(SnpSuratIndex::PAGE_SIZES)],
            'rincian_surat.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])['rincian_surat'];
    }

    /**
     * @param  list<int>  $recordIds
     * @param  array<string, mixed>  $data
     */
    private function suratDetails(Builder $query, array $recordIds, string $tableView, array $data): JsonResponse
    {
        $reviews = $query->getModel() instanceof SnpReview;
        $groups = $query->whereHas($reviews ? 'butir.record' : 'record', fn (Builder $record) => $record->whereKey($recordIds))
            ->latest('id')->get()->groupBy($reviews ? 'butir.id_snp' : 'id_snp');
        $details = [];
        foreach ($groups as $items) {
            $record = $reviews ? $items->first()->butir->record : $items->first()->record;
            $details[$record->id] = view('layouts.partials.'.$tableView, $data + [
                'group' => ['record' => $record, 'items' => $items], 'previewBahan' => [],
            ])->render();
        }

        return response()->json(['surat' => (object) $details])->header('Cache-Control', 'private, no-store');
    }

    public function kompilasiStore(Request $request, int $butir, string $module = 'djsn'): RedirectResponse
    {
        abort_unless(ReviuPutaranService::enabled($module), 404);
        $class = $this->workflow->butirClass($module);
        $permission = 'canCreate'.ucfirst($module).'Kompilasi';
        abort_unless($request->user()?->{$permission}(), 403);
        $validated = $request->validate([
            'putaran_id' => ['nullable', 'integer', 'min:1'],
            'tahap_id' => ['nullable', 'integer', 'min:1'],
            'tahap_kompilasi' => ['required', IsianUnitTahapService::enabled($module) ? 'in:tanggapan,tindak_lanjut' : 'in:tanggapan'],
            'hasil_kompilasi' => ['required', 'string'], 'deliverables' => ['nullable', 'string'],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
            'ubah_tgl' => ['nullable', 'date'],
            'alasan_pengajuan_tgl' => ['nullable', 'string', 'max:2000'],
            ...($module === 'snp' ? SnpCorrespondenceFields::compilationRules() : []),
        ], [], $module === 'snp' ? SnpCorrespondenceFields::COMPILATION_LABELS : []);
        $this->workflow->compile($class::findOrFail($butir), $request->user(), $validated, $request);

        return redirect()->route($module.'.kompilasi.index')->with('success', 'Kompilasi berhasil disimpan dan dikirim ke proses reviu Dewas.');
    }

    public function reviewIndex(Request $request, string $module): View|JsonResponse
    {
        abort_unless(ReviuPutaranService::enabled($module), 404);
        $permission = 'canAccess'.ucfirst($module).'Review';
        abort_unless($request->user()?->{$permission}(), 403);
        $grouped = $module === 'snp';
        $perButir = $grouped && SnpButirWorkflow::enabled();
        $revision = IsianUnitTahapService::enabled($module);
        if ($revision && ! $perButir) {
            app(SuratAwalStatusService::class)->synchronizeModule($module);
        }

        $class = $this->workflow->reviewClass($module);
        $query = $class::query()->whereHas('butir.record');
        if ($perButir && $request->input('status') === ReviuStatus::BelumDitanggapi->value) {
            $query->whereHas('butir', fn (Builder $butir) => $butir->whereNull('closed_review_id')
                ->whereColumn('tb_butir_snp.tahap_aktif_id', 'tb_review.tahap_id'));
        }
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('komite_id', $request->user()->komiteIds());
        }
        $this->filters($query, $request, $module, true);
        foreach (['status', 'tahap_review', 'komite_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        foreach (['tanggal_mulai' => '>=', 'tanggal_selesai' => '<='] as $field => $operator) {
            if ($request->filled($field)) {
                $query->whereDate('updated_at', $operator, $request->input($field));
            }
        }

        $recordIds = $this->detailRecordIds($request, $perButir);
        $deferred = $perButir && $recordIds === null && ! $request->filled('keyword');
        if ($deferred) {
            $query->select(['id', 'id_butir_snp'])->with([
                'butir:id,id_butir_snp,id_snp', 'butir.record:id,id_snp,nomor_surat,perihal_surat,tanggal_surat,status',
            ]);
        } else {
            $query->with([
                'butir.record.putaran', 'butir.tanggapanUnit.unitKerja', 'butir.tanggapanUnit.creator',
                'kompilasiPutaran.creator', 'kompilasiPutaran.updater', 'putaran', 'komite', 'creator', 'updater', 'tanggapan', 'tindakLanjut',
            ]);
            if ($revision) {
                $query->with(['tahapProses', 'butir.record.tahapanProses', 'kompilasiPutaran.bahan', 'riwayatTanggal']);
            }
            if ($perButir) {
                $query->with(['butir.tahapAktif', 'butir.kompilasis', 'butir.reviews', 'butir.tindakLanjuts', 'butir.butirPics', 'butir.record.tahapanProses.putaranAsal']);
            }
        }

        $data = [
            'module' => $module, 'grouped' => $grouped, 'perButir' => $perButir, 'revision' => $revision,
            'workflow' => $this->workflow, 'materialPreview' => $this->preview,
        ];
        if ($recordIds !== null) {
            return $this->suratDetails($query, $recordIds, 'reviu-putaran-table', $data);
        }

        $reviews = $grouped ? app(SnpSuratIndex::class)->paginate($query, $request) : $query->latest('id')->paginate(2)->withQueryString();
        $previewBahan = [];
        if (! $deferred) {
            $visibleReviews = $grouped ? SnpSuratIndex::items($reviews) : $reviews->getCollection();
            $previewBahan = $visibleReviews->mapWithKeys(fn ($review): array => [$review->id => $this->preview->forReview($review, $request->user())])->all();
        }

        return view('layouts.partials.reviu-putaran', $this->viewData($module) + $data + [
            'reviews' => $reviews, 'deferred' => $deferred, 'previewBahan' => $previewBahan, 'statusOptions' => ReviuStatus::options(),
        ]);
    }

    public function reviewUpdate(Request $request, SnpReview|DjsnReview $review): RedirectResponse
    {
        $module = $this->workflow->module($review);
        abort_unless(ReviuPutaranService::enabled($module), 404);
        $permission = 'canReview'.ucfirst($module).'ByKomite';
        abort_unless($request->user()?->{$permission}($review->komite_id), 403);
        abort_unless($this->workflow->canReview($request->user(), $review), 422, 'Reviu ini hanya dapat dibaca atau belum memiliki kompilasi yang valid.');
        $rules = [
            'hasil_review' => ['required', 'string'], 'deliverables' => ['nullable', 'string'],
            'status' => ['required', Rule::in(array_keys(ReviuStatus::options()))],
            'status_pengajuan_tgl' => ['nullable', 'in:pending,disetujui,ditolak'],
            'jatuh_tempo_tl' => ['nullable', 'date_format:Y-m-d'],
            'alasan_jatuh_tempo' => ['nullable', 'string', 'max:2000'],
            'alasan_keputusan_tgl' => ['nullable', 'string', 'max:2000'],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
        ];
        if ($review instanceof SnpReview) {
            $rules['dokumen_memo'] = $rules['dokumen'];
            $rules += SnpCorrespondenceFields::reviewRules($review);
            $rules['tanggal_reviu'] = [
                'exclude_unless:status,'.implode(',', SnpReview::CLOSING_STATUSES),
                'required_without:tanggal_surat_reviu',
                'nullable',
                'date_format:Y-m-d',
            ];
        }
        $labels = $review instanceof SnpReview ? SnpCorrespondenceFields::REVIEW_LABELS : [];
        $data = $request->validate($rules, [], $labels);
        if ($review instanceof SnpReview && in_array($data['status'], SnpReview::CLOSING_STATUSES, true)) {
            $data['tanggal_reviu'] = $data['tanggal_surat_reviu'] ?? $data['tanggal_reviu'];
        }
        $nextRound = $this->workflow->review($review, $request->user(), $data, $request);

        if ($review instanceof SnpReview && SnpButirWorkflow::enabled()) {
            $butir = $review->fresh()->butir;
            $message = match (true) {
                $nextRound !== null => 'Reviu disimpan. Tindak Lanjut Putaran '.$butir->tahapAktif->nomor_putaran.' dibuka untuk butir ini.',
                $butir->record->isWorkflowClosed() => 'Reviu disimpan. Semua butir ditutup dan surat berstatus Selesai.',
                $butir->closed_review_id !== null => 'Reviu disimpan dan butir ini ditutup. Surat masih Dalam proses.',
                default => 'Reviu berhasil disimpan.',
            };

            return redirect()->route('snp.reviu.index')->with('success', $message);
        }

        return redirect()->route($module.'.reviu.index')->with('success', $nextRound
            ? (IsianUnitTahapService::enabled($module)
                ? 'Reviu berhasil disimpan. Tindak Lanjut Putaran '.$review->fresh()->butir->record->tahapAktif->nomor_putaran.' dibuka untuk seluruh unit pada surat ini. Perbaikan diisi melalui halaman Tindak Lanjut. Tanggapan Awal tetap terkunci.'
                : 'Reviu berhasil disimpan. Putaran '.$nextRound->nomor_putaran.' dibuka untuk seluruh unit pada surat ini. Tanggapan baru diisi melalui halaman Tanggapan.')
            : ($review->fresh()->butir->record->closed_at !== null
                ? 'Reviu berhasil disimpan. Surat Close. Unit yang belum mengisi dapat melengkapi putaran terakhir tanpa mengubah keputusan.'
                : 'Reviu berhasil disimpan.'));
    }

    public function kompilasiDokumen(Request $request, int $kompilasi, string $module = 'djsn'): StreamedResponse
    {
        abort_unless(ReviuPutaranService::enabled($module), 404);
        $permission = 'canAccess'.ucfirst($module).'Kompilasi';
        abort_unless($request->user()?->{$permission}(), 403);
        $class = $module === 'snp' ? SnpKompilasi::class : DjsnKompilasi::class;

        return $this->download($class::findOrFail($kompilasi)->dokumen);
    }

    public function reviewDokumen(Request $request, int $review, string $module): StreamedResponse
    {
        abort_unless(ReviuPutaranService::enabled($module), 404);
        $class = $this->workflow->reviewClass($module);
        $model = $class::findOrFail($review);
        $permission = 'canReview'.ucfirst($module).'ByKomite';
        abort_unless($request->user()?->{$permission}($model->komite_id), 403);

        return $this->download($model->dokumen);
    }

    public function download(?string $path): StreamedResponse
    {
        abort_unless($path && Storage::disk('public')->exists($path), 404, 'Dokumen tidak ditemukan.');

        return Storage::disk('public')->download($path);
    }

    private function filters(Builder $query, Request $request, string $module, bool $reviews): void
    {
        if (IsianUnitTahapService::enabled($module) && $request->filled('keterlambatan')) {
            $dates = app(SuratTanggalService::class);
            $value = $request->string('keterlambatan')->toString();
            if ($module === 'snp' && SnpButirWorkflow::enabled()) {
                $reviews ? $query->whereHas('butir', fn ($butir) => $dates->applyButirFilter($butir, $value))
                    : $dates->applyButirFilter($query, $value);
            } else {
                $query->whereHas($reviews ? 'butir.record' : 'record', fn ($record) => $dates->applyFilter($record, $value));
            }
        }
        $prefix = $reviews ? 'butir.' : '';
        foreach (['cluster_id', 'sub_cluster_id'] as $field) {
            if ($request->filled($field)) {
                $relation = $module === 'snp' ? $prefix.'record' : ($reviews ? 'butir' : null);
                $relation
                    ? $query->whereHas($relation, fn (Builder $q) => $q->where($field, $request->input($field)))
                    : $query->where($field, $request->input($field));
            }
        }
        foreach (['unit_kerja_utama_id' => 'utama', 'unit_kerja_pendukung_id' => 'pendukung', 'komite_id' => 'komite'] as $field => $type) {
            if ($request->filled($field) && ! ($reviews && $field === 'komite_id')) {
                $query->whereHas($prefix.'butirPics', fn (Builder $q) => $q->where('jenis_pic', $type)->where($type === 'komite' ? 'komite_id' : 'unit_kerja_id', $request->input($field)));
            }
        }
        if ($request->filled('direktorat_id')) {
            $units = UnitKerja::where('direktorat_id', $request->direktorat_id)->pluck('id');
            $query->whereHas($prefix.'butirPics', fn (Builder $q) => $q->whereIn('jenis_pic', ['utama', 'pendukung'])->whereIn('unit_kerja_id', $units));
        }
        if ($request->filled('keyword')) {
            $keyword = '%'.$request->keyword.'%';
            $query->where(function (Builder $q) use ($reviews, $module, $keyword): void {
                if ($reviews) {
                    $q->where('hasil_review', 'like', $keyword)->orWhere('deliverables', 'like', $keyword)
                        ->orWhereHas('kompilasiPutaran', fn (Builder $c) => $c->where('hasil_kompilasi', 'like', $keyword))
                        ->orWhereHas('butir', fn (Builder $b) => $this->butirKeyword($b, $module, $keyword));
                } else {
                    $this->butirKeyword($q, $module, $keyword);
                }
            });
        }
    }

    private function butirKeyword(Builder $query, string $module, string $keyword): void
    {
        $query->where('id_butir_'.$module, 'like', $keyword)->orWhere('butir_'.$module, 'like', $keyword)
            ->orWhereHas('record', fn (Builder $q) => $q->where('nomor_surat', 'like', $keyword)->orWhere('perihal_surat', 'like', $keyword)->orWhere('id_'.$module, 'like', $keyword))
            ->orWhereHas('tanggapanAktif', fn (Builder $q) => $q->where('tanggapan', 'like', $keyword)->orWhere('deliverables', 'like', $keyword));
    }

    /** @return array<string, mixed> */
    private function viewData(string $module): array
    {
        $class = $module === 'snp' ? SnpCluster::class : DjsnCluster::class;

        return [
            'module' => $module, 'moduleLabel' => $module === 'snp' ? 'SNP Dewas' : 'Rekomendasi DJSN',
            'clusters' => $class::with('subClusters')->orderBy('nama_cluster')->get(),
            'direktorats' => Direktorat::orderBy('nama_direktorat')->get(),
            'unitKerjas' => UnitKerja::orderBy('nama_unit')->get(),
            'komites' => Komite::orderBy('nama_komite')->get(),
        ];
    }
}
