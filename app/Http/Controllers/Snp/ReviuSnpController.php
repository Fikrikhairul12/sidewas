<?php

namespace App\Http\Controllers\Snp;

use App\Enums\ReviuStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ReviuPutaranController;
use App\Http\Requests\SnpCorrespondenceFields;
use App\Models\Direktorat;
use App\Models\Komite;
use App\Models\LogActivity;
use App\Models\SnpCluster;
use App\Models\SnpReview;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\IsianUnitTahapService;
use App\Services\ReportDocumentService;
use App\Services\ReviuPutaranService;
use App\Services\ReviuTahapService;
use App\Services\SnpButirContent;
use App\Services\SnpReviewCorrection;
use App\Services\SnpSuratIndex;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReviuSnpController extends Controller
{
    public function index(Request $request)
    {
        if (ReviuPutaranService::enabled('snp')) {
            return app(ReviuPutaranController::class)->reviewIndex($request, 'snp');
        }

        $user = User::find(Auth::id());

        if (! $user || ! $user->canAccessSnpReview()) {
            abort(403, 'Anda tidak memiliki akses ke halaman reviu SNP.');
        }

        $komiteIds = $user->komiteIds();

        $query = SnpReview::with([
            'butir.record.cluster',
            'butir.record.subCluster',
            'butir.record.butirSnp.reviews.komite',
            'butir.record.butirSnp.kompilasis',
            'butir.tanggapan.creator',
            'butir.tanggapan.butirPic.unitKerja',
            'butir.tindakLanjuts.creator',
            'butir.tindakLanjuts.butirPic.unitKerja',
            'tanggapan.creator',
            'tindakLanjut.creator',
            'kompilasiPutaran',
            'kompilasiTanggapan',
            'kompilasiTindakLanjut',
            'komite',
        ])->whereHas('butir.record');

        if (! $user->isSuperAdmin()) {
            $query->whereIn('komite_id', $komiteIds);
        }

        if ($request->filled('tanggal_mulai')) {
            $query->whereDate('updated_at', '>=', $request->tanggal_mulai);
        }

        if ($request->filled('tanggal_selesai')) {
            $query->whereDate('updated_at', '<=', $request->tanggal_selesai);
        }

        if ($request->filled('cluster_id')) {
            $query->whereHas('butir.record', function ($recordQuery) use ($request) {
                $recordQuery->where('cluster_id', $request->cluster_id);
            });
        }

        if ($request->filled('sub_cluster_id')) {
            $query->whereHas('butir.record', function ($recordQuery) use ($request) {
                $recordQuery->where('sub_cluster_id', $request->sub_cluster_id);
            });
        }

        if ($request->filled('direktorat_id')) {
            $unitKerjaIds = UnitKerja::where('direktorat_id', $request->direktorat_id)
                ->pluck('id')
                ->toArray();

            $query->whereHas('butir.butirPics', function ($picQuery) use ($unitKerjaIds) {
                $picQuery->where('jenis_pic', 'utama')
                    ->whereIn('unit_kerja_id', $unitKerjaIds);
            });
        }

        if ($request->filled('unit_kerja_utama_id')) {
            $query->whereHas('butir.butirPics', function ($picQuery) use ($request) {
                $picQuery->where('jenis_pic', 'utama')
                    ->where('unit_kerja_id', $request->unit_kerja_utama_id);
            });
        }

        if ($request->filled('unit_kerja_pendukung_id')) {
            $query->whereHas('butir.butirPics', function ($picQuery) use ($request) {
                $picQuery->where('jenis_pic', 'pendukung')
                    ->where('unit_kerja_id', $request->unit_kerja_pendukung_id);
            });
        }

        if ($request->filled('komite_id')) {
            $query->where('komite_id', $request->komite_id);
        }

        if ($request->filled('tahap_review')) {
            $query->where('tahap_review', $request->tahap_review);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;

            $query->where(function ($q) use ($keyword) {
                $q->where('id_butir_snp', 'like', "%{$keyword}%")
                    ->orWhere('hasil_review', 'like', "%{$keyword}%")
                    ->orWhere('deliverables', 'like', "%{$keyword}%")
                    ->orWhere('status', 'like', "%{$keyword}%")
                    ->orWhere('tahap_review', 'like', "%{$keyword}%")

                    ->orWhereHas('butir', function ($butirQuery) use ($keyword) {
                        $butirQuery->where('id_butir_snp', 'like', "%{$keyword}%")
                            ->orWhere('butir_snp', 'like', "%{$keyword}%")
                            ->orWhereHas('record', function ($recordQuery) use ($keyword) {
                                $recordQuery->where('id_snp', 'like', "%{$keyword}%")
                                    ->orWhere('nomor_surat', 'like', "%{$keyword}%")
                                    ->orWhere('perihal_surat', 'like', "%{$keyword}%");
                            });
                    })

                    ->orWhereHas('tanggapan', function ($tanggapanQuery) use ($keyword) {
                        $tanggapanQuery->where('tanggapan', 'like', "%{$keyword}%")
                            ->orWhere('deliverables', 'like', "%{$keyword}%");
                    })

                    ->orWhereHas('kompilasiTanggapan', function ($kompilasiQuery) use ($keyword) {
                        $kompilasiQuery->where('status_pengajuan_tgl', 'like', "%{$keyword}%");
                    })

                    ->orWhereHas('tindakLanjut', function ($tlQuery) use ($keyword) {
                        $tlQuery->where('tindak_lanjut', 'like', "%{$keyword}%")
                            ->orWhere('deliverables', 'like', "%{$keyword}%");
                    });
            });
        }

        $reviews = app(SnpSuratIndex::class)->paginate($query, $request, 'created_at');

        $clusters = SnpCluster::with('subClusters')
            ->orderBy('nama_cluster')
            ->get();

        $direktorats = Direktorat::orderBy('nama_direktorat')->get();

        $unitKerjas = UnitKerja::orderBy('nama_unit')->get();

        $komites = Komite::orderBy('nama_komite')->get();

        $statusOptions = [
            'belum_ditanggapi' => 'Belum Ditanggapi',
            'dalam_proses_reviu_dewas' => 'Dalam Proses Reviu Dewas',
            'dalam_proses_tindak_lanjut_direksi' => 'Dalam Proses Tindak Lanjut Direksi',
            'selesai_tuntas' => 'Selesai Tuntas',
        ];

        return view('layouts.snp.reviu', compact(
            'reviews',
            'clusters',
            'direktorats',
            'unitKerjas',
            'komites',
            'statusOptions'
        ));

        // return view('layouts.snp.reviu', compact('reviews'));
    }

    public function correct(Request $request, SnpReview $review, SnpReviewCorrection $correction): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $labels = $review->tahap_review === 'tanggapan' ? SnpCorrespondenceFields::REVIEW_LABELS : ['nomor_surat_direksi' => 'Nomor Surat dari Direksi'];
        $attachmentRules = ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'];
        $data = $request->validate([
            'versi_reviu' => ['required', 'string', 'size:64'],
            'hasil_review' => ['sometimes', 'nullable', 'string'],
            'deliverables' => ['nullable', 'string'],
            'dokumen' => $attachmentRules,
            'dokumen_memo' => $attachmentRules,
            'lepas_dokumen' => ['sometimes', 'boolean'],
            'lepas_dokumen_memo' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'required', Rule::enum(ReviuStatus::class)],
            ...SnpCorrespondenceFields::reviewRules($review),
            'tanggal_reviu' => ['nullable', 'date_format:Y-m-d'],
            'jatuh_tempo_tl' => ['nullable', 'date_format:Y-m-d'],
            'alasan_jatuh_tempo' => ['nullable', 'string', 'max:2000'],
        ], [], $labels);

        $next = $correction->correct($review, $request->user(), $data, $request);
        $message = $next !== null
            ? 'Reviu diperbarui. Tindak Lanjut dibuka untuk butir ini.'
            : 'Reviu berhasil diperbarui.';

        return redirect()->route('snp.reviu.index', ['keyword' => $review->id_butir_snp])->with('success', $message);
    }

    public function update(Request $request, SnpReview $review)
    {
        if (ReviuPutaranService::enabled('snp')) {
            return app(ReviuPutaranController::class)->reviewUpdate($request, $review);
        }

        $user = User::find(Auth::id());

        if (! $user || ! $user->canReviewSnpByKomite($review->komite_id)) {
            abort(403, 'Anda tidak memiliki akses untuk mereviu data ini.');
        }

        $review->load([
            'tanggapan',
            'tindakLanjut',
            'butir.record',
            'kompilasiPutaran',
            'kompilasiTanggapan',
            'kompilasiTindakLanjut',
        ]);

        if (
            ($review->tahap_review === 'tanggapan' && $review->status === 'dalam_proses_tindak_lanjut_direksi') ||
            ($review->tahap_review === 'tindak_lanjut' && $review->status === 'dalam_proses_tindak_lanjut_direksi') ||
            ($review->tahap_review === 'tindak_lanjut' && $review->status === 'selesai_tuntas')
        ) {
            return back()->with('error', 'Reviu ini sudah selesai diproses dan tidak dapat diubah.');
        }

        $labels = $review->tahap_review === 'tanggapan' ? SnpCorrespondenceFields::REVIEW_LABELS : ['nomor_surat_direksi' => 'Nomor Surat dari Direksi'];
        $validated = $request->validate([
            'hasil_review' => ['required', 'string'],
            ...SnpCorrespondenceFields::reviewRules($review),
            'deliverables' => ['nullable', 'string'],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
            'dokumen_memo' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
            'status' => [
                'required',
                'in:belum_ditanggapi,dalam_proses_reviu_dewas,dalam_proses_tindak_lanjut_direksi,selesai_tuntas',
            ],
            'status_pengajuan_tgl' => ['nullable', 'in:pending,disetujui,ditolak'],
        ], [], $labels);

        $validated['hasil_review'] = app(SnpButirContent::class)->normalize(
            $validated['hasil_review'], $review->butir->record->id, 'snp', 'hasil_review', 'Hasil reviu'
        );

        DB::connection('mysql_snp')->transaction(function () use ($request, $validated, $review, $user) {
            $oldReview = $review->toArray();
            $oldTanggapan = $review->tanggapan?->toArray();
            $oldKompilasiTanggapan = $review->kompilasiTanggapan?->toArray();
            $oldKompilasiTindakLanjut = $review->kompilasiTindakLanjut?->toArray();
            $oldRecord = $review->butir?->record?->toArray();

            $dokumenPath = $review->dokumen;
            $dokumenMemoPath = $review->dokumen_memo ?? null;

            if ($request->hasFile('dokumen')) {
                if ($review->dokumen && Storage::disk('public')->exists($review->dokumen)) {
                    Storage::disk('public')->delete($review->dokumen);
                }

                $dokumenPath = $request->file('dokumen')->store('dokumen/reviu-snp', 'public');
            }

            if ($request->hasFile('dokumen_memo')) {
                if ($review->dokumen_memo && Storage::disk('public')->exists($review->dokumen_memo)) {
                    Storage::disk('public')->delete($review->dokumen_memo);
                }

                $dokumenMemoPath = $request->file('dokumen_memo')->store('dokumen/memo-reviu-snp', 'public');
            }

            $review->update($review->withCompilationLetterNumber([
                'hasil_review' => $validated['hasil_review'],
                ...Arr::only($validated, [...SnpReview::LETTER_FIELDS, 'nomor_surat_direksi']),
                'deliverables' => $validated['deliverables'] ?? null,
                'dokumen' => $dokumenPath,
                'dokumen_memo' => $dokumenMemoPath,
                'status' => $validated['status'],
            ]));

            if ($validated['status'] === 'dalam_proses_tindak_lanjut_direksi' && $review->butir) {
                $review->butir->markDalamProses($user->id);
                $review->butir->record?->refresh()->syncStatusFromButir($user->id);
            }

            if (
                $review->tahap_review === 'tindak_lanjut'
                && $validated['status'] === 'selesai_tuntas'
                && $review->butir
            ) {
                $review->butir->markSelesaiTuntas($user->id);
                $review->butir->record?->refresh()->syncStatusFromButir($user->id);
            }

            if ($review->tahap_review === 'tanggapan' && $review->kompilasiTanggapan) {
                $statusPengajuanTanggal = $validated['status_pengajuan_tgl'] ?? 'pending';

                $review->kompilasiTanggapan->update([
                    'status_pengajuan_tgl' => $statusPengajuanTanggal,
                ]);

                if (
                    $statusPengajuanTanggal === 'disetujui'
                    && ! empty($review->kompilasiTanggapan->ubah_tgl)
                    && $review->butir
                    && $review->butir->record
                ) {
                    $review->butir->record->update([
                        'jth_tempo' => $review->kompilasiTanggapan->ubah_tgl,
                        'updated_by' => $user->id,
                    ]);
                }
            }

            LogActivity::create([
                'user_id' => $user->id,
                'type_code' => 'snp',
                'database_name' => 'sidewas_snp',
                'table_name' => 'tb_review',
                'record_key' => $review->id_butir_snp,
                'action' => $review->tahap_review === 'tindak_lanjut'
                    ? 'update_review_tindak_lanjut'
                    : 'update_review_tanggapan',
                'description' => $review->tahap_review === 'tindak_lanjut'
                    ? 'User melakukan reviu tindak lanjut SNP.'
                    : 'User melakukan reviu tanggapan SNP.',
                'old_values' => [
                    'review' => $oldReview,
                    'tanggapan' => $oldTanggapan,
                    'kompilasi_tanggapan' => $oldKompilasiTanggapan,
                    'kompilasi_tindak_lanjut' => $oldKompilasiTindakLanjut,
                    'record' => $oldRecord,
                ],
                'new_values' => [
                    'review' => $review->fresh()->toArray(),
                    'tanggapan' => $review->tanggapan?->fresh()?->toArray(),
                    'kompilasi_tanggapan' => $review->kompilasiTanggapan?->fresh()?->toArray(),
                    'kompilasi_tindak_lanjut' => $review->kompilasiTindakLanjut?->fresh()?->toArray(),
                    'record' => $review->butir?->record?->fresh()?->toArray(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        return redirect()
            ->route('snp.reviu.index')
            ->with('success', 'Reviu SNP berhasil disimpan.');
    }

    public function downloadDokumen(SnpReview $review)
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canReviewSnpByKomite($review->komite_id)) {
            abort(403, 'Anda tidak memiliki akses untuk mengunduh dokumen ini.');
        }

        if (ReviuPutaranService::enabled('snp') && $review->kompilasi_id !== null) {
            if (IsianUnitTahapService::enabled('snp')) {
                abort_unless(app(ReviuTahapService::class)->hasVerifiedCompilation($review), 422, 'Salinan kompilasi perlu rekonsiliasi.');

                return app(ReportDocumentService::class)->response(data_get($review->kompilasiPutaran->salinan_konteks, 'kompilasi.dokumen'), download: true);
            }

            return app(ReviuPutaranController::class)->download($review->kompilasiPutaran?->dokumen);
        }

        $review->load([
            'kompilasiTanggapan',
            'kompilasiTindakLanjut',
        ]);

        $kompilasi = null;

        if ($review->tahap_review === 'tanggapan') {
            $kompilasi = $review->kompilasiTanggapan;
        }

        if ($review->tahap_review === 'tindak_lanjut') {
            $kompilasi = $review->kompilasiTindakLanjut;
        }

        $dokumen = $kompilasi?->dokumen;

        if (! $dokumen) {
            abort(404, 'Dokumen kompilasi tidak ditemukan.');
        }

        $filePath = storage_path('app/public/'.$dokumen);

        if (! file_exists($filePath)) {
            abort(404, 'File tidak ditemukan di storage.');
        }

        return response()->download($filePath);
    }

    public function downloadDokumenMemo(SnpReview $review)
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canReviewSnpByKomite($review->komite_id)) {
            abort(403, 'Anda tidak memiliki akses untuk mengunduh dokumen memo reviu.');
        }

        if (! $review->dokumen_memo) {
            abort(404, 'Dokumen memo reviu tidak ditemukan.');
        }

        $filePath = storage_path('app/public/'.$review->dokumen_memo);

        if (! file_exists($filePath)) {
            abort(404, 'File tidak ditemukan di storage.');
        }

        return response()->download($filePath);
    }
}
