<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Enums\SuratStatus;
use App\Enums\TahapProses;
use App\Models\SnpButir;
use App\Models\SnpReview;
use App\Models\SuratPutaran;
use App\Models\SuratTahap;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SnpButirWorkflow
{
    public static function enabled(): bool
    {
        $request = app()->bound('request') ? request() : null;
        // Console commands also bind a request. Cache only within a routed HTTP request.
        $attributes = $request?->route() !== null ? $request->attributes : null;
        $cacheKey = self::class.'.enabled';
        $enabled = $attributes?->get($cacheKey);

        if ($enabled === null) {
            $enabled = DB::connection('mysql_snp')->getSchemaBuilder()->hasColumn('tb_butir_snp', 'tahap_aktif_id');
            $attributes?->set($cacheKey, $enabled);
        }

        return $enabled;
    }

    public static function terminal(?string $status): bool
    {
        return in_array($status, [ReviuStatus::TindakLanjutSesuai->value, ReviuStatus::TidakDapatDitindaklanjuti->value, 'selesai_tuntas'], true);
    }

    public function active(SnpButir $butir): ?SuratTahap
    {
        if ($butir->record === null || $butir->tahap_aktif_id === null) {
            return null;
        }
        $stage = $butir->tahapAktif;

        return $stage !== null && $this->matches($butir, $stage) ? $stage : null;
    }

    public function matches(SnpButir $butir, SuratTahap $stage): bool
    {
        return (int) $stage->record_id === (int) $butir->record->id
            && (! $stage->butir_snp_id || (int) $stage->butir_snp_id === (int) $butir->id);
    }

    public function stages(SnpButir $butir): Collection
    {
        $historicalIds = $butir->tanggapanUnit->concat($butir->tindakLanjuts)->concat($butir->kompilasis)
            ->concat($butir->reviews)->pluck('tahap_id')->push($butir->tahap_aktif_id)->filter()->unique();

        return $butir->record->tahapanProses->filter(fn (SuratTahap $stage): bool => (int) $stage->butir_snp_id === (int) $butir->id
            || ! $stage->butir_snp_id && $historicalIds->contains($stage->id))->values();
    }

    public function number(SnpButir $butir, SuratTahap $stage): ?int
    {
        if ($stage->butir_snp_id || $stage->nomor_putaran === null || $stage->tahap_proses !== TahapProses::TindakLanjut) {
            return $stage->nomor_putaran;
        }

        return $this->stages($butir)->filter(fn (SuratTahap $item): bool => $item->tahap_proses === TahapProses::TindakLanjut
            && ! $item->butir_snp_id && $item->nomor_putaran !== null && $item->nomor_putaran <= $stage->nomor_putaran)->count();
    }

    public function closedLabel(SnpButir $butir): ?string
    {
        return $butir->closed_review_id === null ? null : ReviuStatus::labelFor($butir->keputusanPenutupan?->status);
    }

    public function isAfterClose(SnpButir $butir, Model $source): bool
    {
        return $source->submitted_after_close_at !== null && $butir->closed_review_id !== null
            && ($butir->closed_at === null || $source->submitted_after_close_at >= $butir->closed_at);
    }

    /** The caller holds the letter lock for every stage and decision mutation. */
    public function setActive(SnpButir $butir, SuratTahap $stage): void
    {
        $butir->forceFill(['tahap_aktif_id' => $stage->id])->saveQuietly();
        $butir->setRelation('tahapAktif', $stage);
        if ($butir->record->relationLoaded('tahapanProses')) {
            $history = $butir->record->tahapanProses->reject(fn (SuratTahap $item): bool => $item->id === $stage->id);
            $butir->record->setRelation('tahapanProses', $history->push($stage)->values());
        }
    }

    public function prepareInitial(SnpButir $butir, ?int $actorId): SuratTahap
    {
        $record = $butir->record;
        $round = app(SuratPutaranService::class)->legacyFor($record->getConnectionName(), $record->getRawOriginal());
        $stage = $record->tahapanProses()->firstOrCreate(['kunci_asal' => 'butir:'.$butir->id.':tanggapan_awal'], [
            'butir_snp_id' => $butir->id, 'putaran_asal_id' => $round->id, 'tahap_proses' => TahapProses::TanggapanAwal,
            'nomor_putaran' => 0, 'bukti_tanggal' => ['menunggu_publikasi_R5' => true], 'created_by' => $actorId,
        ]);
        $this->setActive($butir, $stage);
        $record->setRelation('putaran', $record->putaran()->lockForUpdate()->get());

        return $stage;
    }

    public function openFollowUp(SnpReview $review, SuratTahap $previous, User $user, array $data): SuratPutaran
    {
        $butir = $review->butir;
        $record = $butir->record;
        $stages = $this->stages($butir);
        abort_if($stages->contains(fn (SuratTahap $stage): bool => $stage->nomor_putaran === null || $stage->status_pemetaan !== 'terpetakan'),
            422, 'Rekonsiliasi riwayat tahap butir diperlukan sebelum membuka putaran berikutnya.');

        $existing = $record->tahapanProses->firstWhere('kunci_asal', 'reviu:'.$review->id);
        if ($existing !== null) {
            $lastDecision = $existing->riwayatTanggal()->reorder('id', 'desc')->first();
            abort_unless($this->ownsFollowUp($review, $existing) && $existing->archived_at !== null
                && $lastDecision?->jenis === SuratTanggalService::FOLLOW_UP_CANCELLED && ! $this->hasSavedWork($existing),
                422, 'Putaran yang sudah memiliki riwayat proses tidak dapat dibuka kembali.');

            $this->archiveOwnedStage($previous, $user);
            $this->restoreOwnedStage($existing);
            $round = $existing->putaranAsal;
            if (isset($data['nomor_surat_direksi'])) {
                $round->update(['nomor_surat_direksi' => $data['nomor_surat_direksi']]);
            }
            app(SuratTanggalService::class)->assignFollowUp($existing, $review, $user, $data, resumed: true);
            $this->setActive($butir, $existing);

            return $round;
        }

        $this->archiveOwnedStage($previous, $user);
        $number = ((int) $stages->max(fn (SuratTahap $stage) => $this->number($butir, $stage))) + 1;
        $round = $record->putaran()->create([
            'nomor_putaran' => ((int) $record->putaran->max('nomor_putaran')) + 1,
            ...array_intersect_key($data, ['nomor_surat_direksi' => true]),
            'opened_at' => now(), 'created_by' => $user->id,
        ]);
        app(SuratPutaranPenugasan::class)->capture($round, $butir);
        $next = $record->tahapanProses()->create([
            'butir_snp_id' => $butir->id, 'putaran_asal_id' => $round->id, 'kunci_asal' => 'reviu:'.$review->id,
            'tahap_proses' => TahapProses::TindakLanjut, 'nomor_putaran' => $number,
            'bukti_pemetaan' => ['review_id' => $review->id, 'kompilasi_id' => $review->kompilasi_id, 'tahap_sebelumnya_id' => $previous->id],
            'penugasan_unit' => $round->penugasan_unit, 'mulai_at' => now(), 'created_by' => $user->id,
        ]);
        app(SuratTanggalService::class)->assignFollowUp($next, $review, $user, $data);
        $this->setActive($butir, $next);

        return $round;
    }

    public function reviewLetterNumber(SnpReview $review): ?string
    {
        $number = $review->nomor_surat_direksi;
        if (filled($number) || $review->status !== ReviuStatus::TindakLanjutBelumSesuai->value) {
            return $number;
        }

        $followUp = $review->butir?->record?->tahapanProses->firstWhere('kunci_asal', 'reviu:'.$review->id);

        return $followUp !== null && $this->ownsFollowUp($review, $followUp) ? $followUp->putaranAsal->nomor_surat_direksi : null;
    }

    public function cancellableFollowUp(SnpReview $review): ?SuratTahap
    {
        $butir = $review->butir;
        $current = $this->active($butir);

        return $butir->closed_review_id === null && $current !== null && $current->archived_at === null
            && $this->ownsFollowUp($review, $current) && ! $this->hasSavedWork($current) ? $current : null;
    }

    /** Cancel an unused successor under the letter lock and return to the reviewed stage. */
    public function cancelFollowUp(SnpReview $review, User $user): SuratTahap
    {
        $followUp = $this->cancellableFollowUp($review);
        abort_unless($followUp !== null, 422, 'Putaran berikutnya sudah memiliki isian, kompilasi, atau reviu.');

        $this->archiveOwnedStage($followUp, $user);
        app(SuratTanggalService::class)->cancelFollowUp($followUp, $review, $user);
        $this->restoreOwnedStage($review->tahapProses);
        $this->setActive($review->butir, $review->tahapProses);

        return $followUp;
    }

    private function ownsFollowUp(SnpReview $review, SuratTahap $stage): bool
    {
        return $stage->tahap_proses === TahapProses::TindakLanjut
            && (int) $stage->butir_snp_id === (int) $review->butir->id
            && $stage->kunci_asal === 'reviu:'.$review->id
            && (int) ($stage->bukti_pemetaan['tahap_sebelumnya_id'] ?? 0) === (int) $review->tahap_id
            && $stage->putaranAsal !== null && ! $stage->putaranAsal->isLegacy();
    }

    private function hasSavedWork(SuratTahap $stage): bool
    {
        return $stage->tindakLanjutSumber()->exists() || $stage->tanggapanSumber()->exists()
            || $stage->kompilasi()->exists() || $stage->reviu()->exists() || $stage->bahan()->exists();
    }

    private function archiveOwnedStage(SuratTahap $stage, User $user): void
    {
        if (! $stage->butir_snp_id) {
            return;
        }
        $stage->forceFill(['archived_at' => now()])->save();
        if (! $stage->putaranAsal->isLegacy()) {
            $stage->putaranAsal->update(['archived_at' => now(), 'archived_by' => $user->id]);
        }
    }

    /** Restore only the archive markers affected by a correction. */
    private function restoreOwnedStage(SuratTahap $stage): void
    {
        if (! $stage->butir_snp_id || $stage->archived_at === null) {
            return;
        }
        $round = $stage->putaranAsal;
        $stage->newQuery()->whereKey($stage->id)->update(['archived_at' => null]);
        if (! $round->isLegacy()) {
            $round->newQuery()->whereKey($round->id)->update(['archived_at' => null, 'archived_by' => null]);
        }
        $stage->refresh();
    }

    /** Reopen the affected butir and its letter after a terminal decision is corrected. */
    public function reopenAfterCorrection(SnpButir $butir, User $user): void
    {
        $butir->forceFill(['closed_review_id' => null, 'closed_at' => null, 'updated_by' => $user->id])->saveQuietly();
        $butir->unsetRelation('keputusanPenutupan');
        $record = $butir->record;
        $record->newQuery()->whereKey($record->id)->update([
            'status' => SuratStatus::Proses->value,
            'closed_at' => null,
            'closed_by' => null,
            'closed_review_id' => null,
            'closed_putaran_id' => null,
            'updated_by' => $user->id,
        ]);
        $record->unsetRelation('butirSnp')->refresh();
    }

    public function close(SnpReview $review, User $user): void
    {
        $butir = $review->butir;
        $butir->forceFill([
            'closed_review_id' => $review->id, 'closed_at' => now(), 'updated_by' => $user->id,
        ])->saveQuietly();
        $record = $butir->record;
        $closed = ! $record->butirSnp()->whereNull('closed_review_id')->exists();
        $record->forceFill([
            'status' => $closed ? SuratStatus::Selesai->value : SuratStatus::Proses->value,
            'closed_at' => $closed ? $butir->closed_at : null, 'closed_by' => $closed ? $user->id : null,
            'closed_review_id' => $closed ? $review->id : null, 'closed_putaran_id' => $closed ? $review->putaran_id : null,
            'updated_by' => $user->id,
        ])->save();
        $record->unsetRelation('butirSnp');
    }

    public static function statusLabel(?string $status): string
    {
        return $status === SuratStatus::Proses->value ? 'Dalam proses' : SuratStatus::labelFor($status);
    }
}
