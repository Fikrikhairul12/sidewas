<?php

namespace App\Services;

use App\Enums\TahapProses;
use App\Models\DjsnButir;
use App\Models\DjsnRecord;
use App\Models\DjsnReview;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpReview;
use App\Models\SuratTahap;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SuratTanggalService
{
    public const FOLLOW_UP_CANCELLED = 'pembatalan_tindak_lanjut';

    public function enabled(string $connection): bool
    {
        return IsianUnitTahapService::enabled($connection) && DB::connection($connection)->getSchemaBuilder()->hasTable('tb_surat_tanggal_riwayat');
    }

    public function suggestedDate(): string
    {
        return now('Asia/Jakarta')->addDays(14)->toDateString();
    }

    public function endOfDate(string $date): Carbon
    {
        return Carbon::parse($date, 'Asia/Jakarta')->endOfDay();
    }

    public function deadline(?SuratTahap $stage, SnpButir|DjsnButir|null $butir = null): ?Carbon
    {
        if ($stage === null) {
            return null;
        }
        if ($butir instanceof SnpButir && ! $stage->butir_snp_id && SnpButirWorkflow::enabled()
            && $stage->tahap_proses === TahapProses::TindakLanjut) {
            $approvals = $stage->riwayatTanggal->where('jenis', 'pengajuan_disetujui');
            $ownApproval = $approvals->whereIn('review_id', $butir->reviews->pluck('id'))->last();
            if ($ownApproval !== null) {
                return $this->endOfDate($ownApproval->tanggal_baru->toDateString());
            }
            $base = $approvals->first()?->tanggal_lama;
            if ($base !== null) {
                return $this->endOfDate($base->toDateString());
            }
        }

        return $stage->tanggal_ditetapkan_at !== null && $stage->jatuh_tempo !== null
            ? $this->endOfDate($stage->jatuh_tempo->toDateString()) : null;
    }

    public function recordDeadline(Model $record): ?Carbon
    {
        if ($record instanceof SnpRecord && SnpButirWorkflow::enabled()) {
            $butir = $this->nearestButir($record);

            return $this->deadline($butir?->tahapAktif, $butir);
        }
        if (IsianUnitTahapService::enabled($record->getConnectionName()) && ($record instanceof SnpRecord || $record instanceof DjsnRecord)) {
            return $this->deadline($record->tahapAktif ?? $record->tahapanProses->firstWhere('tahap_proses', TahapProses::TanggapanAwal));
        }

        return $record->getAttribute('jth_tempo') === null ? null : Carbon::parse($record->jth_tempo);
    }

    /** Prepare a new letter at its first butir creation, before any saved-status synchronization. */
    public function preparePublication(SnpButir|DjsnButir $butir): void
    {
        if (! $this->enabled($butir->getConnectionName())) {
            return;
        }
        $butir->getConnection()->transaction(function () use ($butir): void {
            $record = $butir->record()->lockForUpdate()->firstOrFail();
            if ($butir instanceof SnpButir && SnpButirWorkflow::enabled()) {
                $butir->setRelation('record', $record);
                app(SnpButirWorkflow::class)->prepareInitial($butir, $butir->created_by);

                return;
            }
            if ($record->isWorkflowClosed() || $record->pernah_terbit || $record->putaran_aktif_id !== null) {
                return;
            }
            $module = SuratTahap::moduleFor($butir->getConnectionName());
            if ($butir->newQuery()->where('id_'.$module, $record->{'id_'.$module})->lockForUpdate()->get()->count() !== 1) {
                return;
            }
            $stage = $record->tahapanProses()->where('tahap_proses', TahapProses::TanggapanAwal->value)->lockForUpdate()->first();
            if ($stage?->mulai_at !== null || $stage?->archived_at !== null || $stage?->tanggal_ditetapkan_at !== null) {
                return;
            }
            if ($stage === null) {
                $round = app(SuratPutaranService::class)->legacyFor($butir->getConnectionName(), $record->getRawOriginal());
                $stage = $record->tahapanProses()->create([
                    'putaran_asal_id' => $round->id, 'kunci_asal' => 'tanggapan_awal', 'tahap_proses' => TahapProses::TanggapanAwal,
                    'nomor_putaran' => 0, 'asal_pemetaan' => 'aplikasi', 'status_pemetaan' => 'terpetakan', 'created_by' => $butir->created_by,
                ]);
            }
            $stage->saveTanggal(['bukti_tanggal' => ($stage->bukti_tanggal ?? []) + ['menunggu_publikasi_R5' => true]]);
        });
    }

    /** A unit assignment makes an actually published butir available; opening a page never starts the clock. */
    public function publicationAssigned(Model $pic): void
    {
        if (! $this->enabled($pic->getConnectionName()) || ! in_array($pic->jenis_pic, ['utama', 'pendukung'], true) || $pic->unit_kerja_id === null) {
            return;
        }
        $butir = $pic->butir()->first();
        if ($butir === null || $butir->status === 'draft') {
            return;
        }
        $butir->getConnection()->transaction(function () use ($butir, $pic): void {
            $record = $butir->record()->lockForUpdate()->firstOrFail();
            $scoped = $butir instanceof SnpButir && SnpButirWorkflow::enabled();
            $stage = $scoped ? $butir->tahapAktif()->where('butir_snp_id', $butir->id)->lockForUpdate()->first()
                : $record->tahapanProses()->where('tahap_proses', TahapProses::TanggapanAwal->value)->lockForUpdate()->first();
            if ($record->isWorkflowClosed() || ($scoped ? $butir->closed_review_id !== null : $record->putaran_aktif_id !== null) || $stage === null
                || $stage->archived_at !== null || $stage->mulai_at !== null || $stage->tanggal_ditetapkan_at !== null
                || ! ($stage->bukti_tanggal['menunggu_publikasi_R5'] ?? false)) {
                return;
            }
            $start = now('Asia/Jakarta');
            $letterDeadline = $record instanceof SnpRecord ? $record->tenggat_tanggapan_awal : null;
            $stage->saveTanggal([
                'mulai_at' => $start, 'jatuh_tempo' => ($letterDeadline ?? $start->copy()->addDays(14))->toDateString(),
                'tanggal_ditetapkan_at' => $start, 'tanggal_ditetapkan_by' => Auth::id() ?? $pic->created_by,
                'bukti_tanggal' => array_merge($stage->bukti_tanggal ?? [], ['aturan' => 'BRD_1_4_R5', 'menunggu_publikasi_R5' => false,
                    'butir_id' => $butir->id, 'butir_pic_id' => $pic->id, 'tersedia_at' => $start->toISOString()]),
            ]);
            if (! $scoped) {
                $record->forceFill(['tahap_aktif_id' => $stage->id])->save();
            }
            $this->history($stage, 'publikasi_awal', 'publikasi:'.$stage->id, null, $stage->jatuh_tempo->toDateString(),
                $letterDeadline === null ? 'Batas respons awal 14 hari kalender sejak butir pertama tersedia bagi unit.'
                    : 'Batas respons awal 14 hari kerja mulai hari kerja setelah tanggal surat.',
                Auth::id() ?? $pic->created_by, ['butir_id' => $butir->id, 'butir_pic_id' => $pic->id]);
            app(SuratAwalStatusService::class)->synchronizeRecord($record);
        });
    }

    /** @param array<string, mixed> $data */
    public function validateCompilation(?SuratTahap $stage, array $data, SnpButir|DjsnButir|null $butir = null): void
    {
        if (empty($data['ubah_tgl'])) {
            return;
        }
        if ($stage?->tahap_proses !== TahapProses::TindakLanjut || $this->deadline($stage, $butir) === null) {
            throw ValidationException::withMessages(['ubah_tgl' => 'Pengajuan tanggal hanya untuk putaran Tindak Lanjut dengan jatuh tempo terverifikasi. Batas respons awal tidak dapat diubah.']);
        }
        validator($data, ['ubah_tgl' => ['required', 'date_format:Y-m-d', 'after:'.now('Asia/Jakarta')->toDateString()],
            'alasan_pengajuan_tgl' => ['required', 'string', 'max:2000']])->validate();
    }

    /** @param array<string, mixed> $data */
    public function validateReview(SnpReview|DjsnReview $review, array $data): void
    {
        if ($data['status'] === 'tindak_lanjut_belum_sesuai') {
            validator($data, [
                'jatuh_tempo_tl' => ['required', 'date_format:Y-m-d', 'after:'.now('Asia/Jakarta')->toDateString()],
                'alasan_jatuh_tempo' => [($data['jatuh_tempo_tl'] ?? null) === $this->suggestedDate() ? 'nullable' : 'required', 'string', 'max:2000'],
            ])->validate();
        }
        if (! in_array($data['status_pengajuan_tgl'] ?? 'pending', ['disetujui', 'ditolak'], true)) {
            return;
        }
        if ($review->tahapProses?->tahap_proses !== TahapProses::TindakLanjut || $review->kompilasiPutaran?->ubah_tgl === null) {
            throw ValidationException::withMessages(['status_pengajuan_tgl' => 'Tidak ada pengajuan tanggal Tindak Lanjut untuk diputuskan.']);
        }
        $compilation = $review->kompilasiPutaran;
        if ($compilation->status_pengajuan_tgl !== 'pending') {
            throw ValidationException::withMessages(['status_pengajuan_tgl' => 'Pengajuan tanggal sudah diputuskan dan tidak boleh diubah.']);
        }
        validator($data, ['alasan_keputusan_tgl' => ['required', 'string', 'max:2000']])->validate();
        if ($data['status_pengajuan_tgl'] === 'disetujui' && ! $compilation->ubah_tgl->isAfter(now('Asia/Jakarta')->startOfDay())) {
            throw ValidationException::withMessages(['status_pengajuan_tgl' => 'Tanggal yang disetujui harus sesudah tanggal reviu saat ini.']);
        }
    }

    /** @param array<string, mixed> $data */
    public function assignFollowUp(SuratTahap $stage, SnpReview|DjsnReview $review, User $user, array $data, bool $resumed = false): void
    {
        $previousDate = $resumed ? $stage->jatuh_tempo?->toDateString() : null;
        $stage->saveTanggal([
            'jatuh_tempo' => $data['jatuh_tempo_tl'], 'tanggal_ditetapkan_at' => now(), 'tanggal_ditetapkan_by' => $user->id,
            'bukti_tanggal' => ['aturan' => 'BRD_1_4_R5', 'review_id' => $review->id, 'saran_sistem' => $this->suggestedDate()],
        ]);
        $key = 'penetapan:'.$stage->id.($resumed ? ':'.Str::uuid() : '');
        $this->history($stage, 'penetapan_tindak_lanjut', $key, $previousDate, $data['jatuh_tempo_tl'],
            filled($data['alasan_jatuh_tempo'] ?? null) ? $data['alasan_jatuh_tempo'] : 'Usulan sistem: tanggal reviu ditambah 14 hari kalender.',
            $user->id, ['review_id' => $review->id, 'saran_sistem' => $this->suggestedDate()], $review);
    }

    public function cancelFollowUp(SuratTahap $stage, SnpReview $review, User $user): void
    {
        $this->history($stage, self::FOLLOW_UP_CANCELLED, 'pembatalan:'.$stage->id.':'.Str::uuid(), $stage->jatuh_tempo?->toDateString(), null,
            'Putaran dibatalkan setelah keputusan reviu dikoreksi.', $user->id, ['review_id' => $review->id], $review);
    }

    /** @param array<string, mixed> $data */
    public function decideProposal(SnpReview|DjsnReview $review, User $user, array $data): void
    {
        $decision = $data['status_pengajuan_tgl'] ?? 'pending';
        if (! in_array($decision, ['disetujui', 'ditolak'], true)) {
            return;
        }
        $stage = $review->tahapProses;
        $compilation = $review->kompilasiPutaran;
        $scoped = $review instanceof SnpReview && SnpButirWorkflow::enabled();
        $oldDate = $this->deadline($stage, $review->butir)?->toDateString();
        $compilation->forceFill(['status_pengajuan_tgl' => $decision, 'updated_by' => $user->id])->save();
        if ($decision === 'disetujui' && (! $scoped || $stage->butir_snp_id)) {
            $stage->saveTanggal(['jatuh_tempo' => $compilation->ubah_tgl, 'tanggal_ditetapkan_at' => now(), 'tanggal_ditetapkan_by' => $user->id]);
        }
        $this->history($stage, 'pengajuan_'.$decision, 'pengajuan:'.$compilation->id, $oldDate, $compilation->ubah_tgl->toDateString(),
            $data['alasan_keputusan_tgl'], $user->id, ['status' => $decision, 'alasan_pengajuan' => $compilation->alasan_pengajuan_tgl], $review);
    }

    public function markSubmission(Model $source, SuratTahap $stage, SnpButir|DjsnButir|null $butir = null): void
    {
        if (! $this->enabled($source->getConnectionName())) {
            return;
        }
        $deadline = $this->deadline($stage, $butir);
        $source->forceFill(['jatuh_tempo_saat_pengisian' => $deadline?->toDateString(),
            'submitted_late_at' => $deadline !== null && now('Asia/Jakarta')->greaterThan($deadline) ? now() : null]);
    }

    /** @return array<string, mixed> */
    public function presentation(SnpRecord|DjsnRecord $record, ?SuratTahap $stage = null, SnpButir|DjsnButir|null $butir = null): array
    {
        $scoped = $record instanceof SnpRecord && SnpButirWorkflow::enabled();
        $recordSummary = $scoped && $butir === null && $stage === null;
        if ($scoped) {
            $butir ??= $stage === null ? $this->nearestButir($record) : null;
            $stage ??= $butir?->tahapAktif;
        } else {
            $stage ??= $record->tahapAktif ?? $record->tahapanProses->firstWhere('tahap_proses', TahapProses::TanggapanAwal);
        }
        $deadline = $this->deadline($stage, $butir);
        $plannedInitial = $deadline === null && $record instanceof SnpRecord && $record->tenggat_tanggapan_awal !== null
            && ($stage?->tahap_proses === TahapProses::TanggapanAwal || ($stage === null && $butir === null && ! $record->isWorkflowClosed()));
        if ($plannedInitial) {
            $deadline = $this->endOfDate($record->tenggat_tanggapan_awal->toDateString());
        }
        $late = $scoped ? ($recordSummary
            ? $record->butirSnp->contains(fn (SnpButir $item): bool => $this->butirIsLate($item))
            : ($butir instanceof SnpButir && $this->butirIsLate($butir, $stage)))
            : $stage !== null && ! $record->isWorkflowClosed() && $record->status !== 'tuntas' && $stage->archived_at === null
                && (int) $record->tahap_aktif_id === (int) $stage->id && $stage->tahap_proses === TahapProses::TindakLanjut
                && $deadline !== null && now('Asia/Jakarta')->greaterThan($deadline) && $this->hasOutstandingOrLate($record, $stage);
        $history = $stage === null || ! $this->enabled($record->getConnectionName()) ? collect() : $stage->riwayatTanggal;
        if ($scoped && $butir instanceof SnpButir && ! $stage?->butir_snp_id) {
            $reviewIds = $butir->reviews->pluck('id');
            $history = $history->filter(fn ($entry): bool => ! str_starts_with($entry->jenis, 'pengajuan_') || $reviewIds->contains($entry->review_id));
        }
        $label = match (true) {
            $plannedInitial => TahapProses::TanggapanAwal->label(),
            $stage !== null => app(ReviuTahapService::class)->label($stage, $butir),
            $scoped && $record->isWorkflowClosed() => 'Semua butir selesai',
            default => 'Belum ada tahap',
        };

        $today = today('Asia/Jakarta');
        $daysRemaining = $deadline !== null && $stage?->archived_at === null && ! $record->isWorkflowClosed()
            && $deadline->greaterThanOrEqualTo($today)
            ? (int) $today->diffInDays($deadline->copy()->startOfDay())
            : null;

        return [
            'label' => $recordSummary && $butir !== null ? $label.' · '.$butir->id_butir_snp : $label,
            'mulai' => $stage?->mulai_at === null ? null : $stage->mulai_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            'batas' => $deadline === null ? null : $deadline->format('d/m/Y').' 23.59 WIB', 'verified' => $deadline !== null,
            'days_remaining' => $daysRemaining,
            'late' => $late, 'historis' => $record->jth_tempo?->format('d/m/Y'),
            'history' => $history->values()->map(fn ($entry): array => [
                'jenis' => str_replace('_', ' ', $entry->jenis), 'lama' => $entry->tanggal_lama?->format('d/m/Y') ?? '-',
                'diterapkan' => $entry->jenis !== 'pengajuan_ditolak',
                'baru' => $entry->tanggal_baru?->format('d/m/Y') ?? '-', 'alasan' => $entry->alasan,
                'pengguna' => $entry->bukti['pengguna_nama'] ?? ($entry->pengguna_id === null ? 'Sistem' : 'Pengguna #'.$entry->pengguna_id),
                'waktu' => $entry->diputuskan_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            ])->all(),
        ];
    }

    private function nearestButir(SnpRecord $record): ?SnpButir
    {
        $record->loadMissing(['butirSnp.tahapAktif.riwayatTanggal', 'butirSnp.reviews']);

        return $record->butirSnp->whereNull('closed_review_id')->filter(fn (SnpButir $butir): bool => $butir->tahapAktif !== null)
            ->sortBy(fn (SnpButir $butir): int => $this->deadline($butir->tahapAktif, $butir)?->timestamp ?? PHP_INT_MAX)->first();
    }

    private function butirIsLate(SnpButir $butir, ?SuratTahap $stage = null): bool
    {
        $stage ??= $butir->tahapAktif;
        $deadline = $this->deadline($stage, $butir);

        return $butir->closed_review_id === null && $stage?->tahap_proses === TahapProses::TindakLanjut
            && (int) $butir->tahap_aktif_id === (int) $stage->id && $deadline !== null
            && now('Asia/Jakarta')->greaterThan($deadline) && $this->hasOutstandingOrLate($butir->record, $stage, $butir);
    }

    private function hasOutstandingOrLate(SnpRecord|DjsnRecord $record, SuratTahap $stage, ?SnpButir $butir = null): bool
    {
        $db = $record->getConnection();
        foreach (['tb_tanggapan', 'tb_tindak_lanjut'] as $table) {
            if ($db->table($table)->where('tahap_id', $stage->id)->when($butir, fn ($query) => $query->where('id_butir_snp', $butir->id_butir_snp))->whereNotNull('submitted_late_at')->exists()) {
                return true;
            }
        }
        $module = SuratTahap::moduleFor($record->getConnectionName());
        $assigned = $db->table('tb_butir_pic as p')->join('tb_butir_'.$module.' as b', 'p.id_butir_'.$module, '=', 'b.id_butir_'.$module)
            ->where('b.id_'.$module, $record->{'id_'.$module})->when($butir, fn ($query) => $query->where('b.id', $butir->id))->whereIn('p.jenis_pic', ['utama', 'pendukung'])->whereNotNull('p.unit_kerja_id')
            ->get(['p.id_butir_'.$module.' as butir_key', 'p.unit_kerja_id'])
            ->map(fn ($pic): string => $pic->butir_key.':'.$pic->unit_kerja_id);
        foreach ($stage->penugasan_unit ?? [] as $key => $units) {
            if ($butir !== null && $key !== $butir->id_butir_snp) {
                continue;
            }
            foreach ($units as $unit) {
                $assigned->push($key.':'.$unit['id']);
            }
        }
        $filled = $db->table('tb_isian_unit_tahap')->where('tahap_id', $stage->id)->get(['butir_key', 'unit_kerja_id'])
            ->map(fn ($input): string => $input->butir_key.':'.$input->unit_kerja_id);

        return $assigned->unique()->diff($filled)->isNotEmpty();
    }

    /** @return list<int> */
    public function lateButirIds(): array
    {
        return $this->lateSnpButirs()->pluck('id')->values()->all();
    }

    private function lateSnpButirs(): LazyCollection
    {
        return SnpButir::whereNull('closed_review_id')->whereHas('tahapAktif', fn (Builder $stage) => $stage
            ->where('tahap_proses', TahapProses::TindakLanjut->value)->whereNotNull('tanggal_ditetapkan_at'))
            ->with('record', 'tahapAktif.riwayatTanggal', 'reviews')->lazyById()
            ->filter(fn (SnpButir $butir): bool => $this->butirIsLate($butir));
    }

    /** @return list<int> */
    public function lateRecordIds(string $module): array
    {
        if ($module === 'snp' && SnpButirWorkflow::enabled()) {
            return $this->lateSnpButirs()->pluck('record.id')->unique()->values()->all();
        }
        $class = $module === 'snp' ? SnpRecord::class : DjsnRecord::class;

        return $class::with('tahapAktif')->whereNull('closed_at')->whereNotIn('status', ['tuntas', 'tindak_lanjut_sesuai', 'tidak_dapat_ditindaklanjuti'])
            ->whereHas('tahapAktif', fn ($stage) => $stage
                ->where('tahap_proses', TahapProses::TindakLanjut->value)->whereNull('archived_at')->whereNotNull('tanggal_ditetapkan_at')
                ->where('jatuh_tempo', '<', now('Asia/Jakarta')->toDateString()))->get()
            ->filter(fn ($record): bool => $this->hasOutstandingOrLate($record, $record->tahapAktif))->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function applyButirFilter(Builder $query, string $value): void
    {
        if (in_array($value, ['terlambat', 'tidak_terlambat'], true)) {
            $ids = $this->lateButirIds();
            $value === 'terlambat' ? $query->whereKey($ids) : $query->whereKeyNot($ids);
        }
    }

    public function applyFilter(Builder $query, string $value): void
    {
        if (! in_array($value, ['terlambat', 'tidak_terlambat'], true)) {
            return;
        }
        $ids = $this->lateRecordIds(SuratTahap::moduleFor($query->getModel()->getConnectionName()));
        $value === 'terlambat' ? $query->whereIn('tb_record.id', $ids) : $query->whereNotIn('tb_record.id', $ids);
    }

    /** @param array<string, mixed> $evidence */
    private function history(SuratTahap $stage, string $kind, string $key, ?string $old, ?string $new, string $reason, ?int $actor, array $evidence, SnpReview|DjsnReview|null $review = null): void
    {
        $stage->riwayatTanggal()->create(['record_id' => $stage->record_id, 'kompilasi_id' => $review?->kompilasi_id, 'review_id' => $review?->id,
            'kunci' => $key, 'jenis' => $kind, 'tanggal_lama' => $old, 'tanggal_baru' => $new, 'alasan' => $reason,
            'pengguna_id' => $actor, 'diputuskan_at' => now(), 'bukti' => $evidence + ['aturan' => 'BRD_1_4_R5',
                'pengguna_nama' => $actor === null ? 'Sistem' : User::find($actor)?->name,
                'surat' => $stage->surat->getRawOriginal()]]);
    }
}
