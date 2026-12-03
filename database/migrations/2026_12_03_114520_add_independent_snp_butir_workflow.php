<?php

use App\Enums\ReviuStatus;
use App\Enums\SuratStatus;
use App\Enums\TahapProses;
use App\Models\SnpArsip;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql_snp');
        if (! $schema->hasColumn('tb_surat_tahap', 'butir_snp_id')) {
            $schema->table('tb_surat_tahap', fn (Blueprint $table) => $table->unsignedBigInteger('butir_snp_id')->default(0));
        }
        if (! $schema->hasIndex('tb_surat_tahap', 'snp_tahap_butir_nomor_unique')) {
            $schema->table('tb_surat_tahap', fn (Blueprint $table) => $table->unique(
                ['record_id', 'butir_snp_id', 'tahap_proses', 'nomor_putaran'], 'snp_tahap_butir_nomor_unique',
            ));
        }
        if ($schema->hasIndex('tb_surat_tahap', 'surat_tahap_nomor_unique')) {
            $schema->table('tb_surat_tahap', fn (Blueprint $table) => $table->dropUnique('surat_tahap_nomor_unique'));
        }
        if (! $schema->hasColumn('tb_butir_snp', 'tahap_aktif_id')) {
            $schema->table('tb_butir_snp', function (Blueprint $table): void {
                $table->foreignId('tahap_aktif_id')->nullable()->constrained('tb_surat_tahap')->restrictOnDelete();
                $table->unsignedBigInteger('closed_review_id')->nullable()->index();
                $table->timestamp('closed_at')->nullable();
            });
        }
        if (! $schema->hasColumn('tb_record', 'snp_alur_lama')) {
            $schema->table('tb_record', fn (Blueprint $table) => $table->json('snp_alur_lama')->nullable());
        }

        if ($schema->hasTable('tb_arsip_snp')) {
            if (! $schema->hasColumn('tb_arsip_snp', 'status')) {
                $schema->table('tb_arsip_snp', fn (Blueprint $table) => $table->string('status', 30)->nullable()->index());
            }
            SnpArsip::whereNull('status')->lazyById()->each(function (SnpArsip $arsip): void {
                $arsip->forceFill(['status' => $arsip->statusSuratArsip()])->timestamps = false;
                $arsip->saveQuietly();
            });
        }

        $db = DB::connection('mysql_snp');
        $db->table('tb_record')->whereNull('snp_alur_lama')->select('id')->chunkById(100, function (Collection $records) use ($db): void {
            foreach ($records as $record) {
                $db->transaction(fn () => $this->repair($db, $record->id));
            }
        });
    }

    private function repair(Connection $db, int $recordId): void
    {
        $record = $db->table('tb_record')->where('id', $recordId)->lockForUpdate()->first();
        if ($record === null || $record->snp_alur_lama !== null) {
            return;
        }
        $butirs = $db->table('tb_butir_snp')->where('id_snp', $record->id_snp)->lockForUpdate()->get();
        if ($butirs->isEmpty() && $record->status === SuratStatus::Draft->value && $record->closed_at === null) {
            return;
        }
        $stages = $db->table('tb_surat_tahap')->where('record_id', $recordId)->orderBy('id')->get()->keyBy('id');
        $initial = $stages->firstWhere('tahap_proses', TahapProses::TanggapanAwal->value);
        $closures = collect();
        foreach ($butirs as $butir) {
            $reviews = $db->table('tb_review')->where('id_butir_snp', $butir->id_butir_snp)->orderBy('id')->get();
            $decisions = $reviews->whereIn('status', [
                ReviuStatus::TindakLanjutSesuai->value, ReviuStatus::TidakDapatDitindaklanjuti->value, 'selesai_tuntas',
                ReviuStatus::TindakLanjutBelumSesuai->value, 'dalam_proses_tindak_lanjut_direksi',
            ])->reject(fn ($review): bool => $review->status === 'selesai_tuntas' && $review->tahap_review !== 'tindak_lanjut');
            $decision = $decisions->last();
            $completed = $decision !== null && in_array($decision->status, [
                ReviuStatus::TindakLanjutSesuai->value, ReviuStatus::TidakDapatDitindaklanjuti->value, 'selesai_tuntas',
            ], true);
            $stageId = $completed ? $decision->tahap_id : $this->stageForOpenButir($db, $record, $butir, $stages, $initial, $reviews, $decision);
            $closedAt = $completed ? ((int) $record->closed_review_id === (int) $decision->id ? $record->closed_at : null)
                ?? $decision->updated_at ?? $decision->created_at : null;
            $db->table('tb_butir_snp')->where('id', $butir->id)->update([
                'tahap_aktif_id' => $stageId, 'closed_review_id' => $completed ? $decision->id : null, 'closed_at' => $closedAt,
            ]);
            if ($completed) {
                $closures->push(['review' => $decision, 'closed_at' => $closedAt]);
            }
        }
        $last = $closures->count() === $butirs->count() ? $closures->sortBy('closed_at')->last() : null;
        $db->table('tb_record')->where('id', $recordId)->update([
            'snp_alur_lama' => json_encode(array_intersect_key((array) $record, array_flip([
                'status', 'tahap_aktif_id', 'putaran_aktif_id', 'closed_at', 'closed_by', 'closed_review_id', 'closed_putaran_id',
            ])), JSON_THROW_ON_ERROR),
            'status' => match (true) {
                $butirs->isEmpty() => SuratStatus::Draft->value,
                $last !== null => SuratStatus::Selesai->value,
                default => SuratStatus::Proses->value,
            },
            'closed_at' => $last['closed_at'] ?? null, 'closed_review_id' => $last['review']->id ?? null,
            'closed_by' => $last['review']->updated_by ?? null, 'closed_putaran_id' => $last['review']->putaran_id ?? null,
        ]);
    }

    private function stageForOpenButir(Connection $db, object $record, object $butir, Collection $stages, ?object $initial, Collection $reviews, ?object $decision): ?int
    {
        $tableForButir = fn (string $table) => $db->table($table)->where('id_butir_snp', $butir->id_butir_snp);
        $candidateIds = $reviews->pluck('tahap_id');
        $hasUnmapped = $reviews->contains('tahap_id', null);
        foreach (['tb_tanggapan', 'tb_tindak_lanjut', 'tb_kompilasi'] as $table) {
            $ids = $tableForButir($table)->pluck('tahap_id');
            $hasUnmapped = $hasUnmapped || $ids->contains(null);
            $candidateIds = $candidateIds->concat($ids);
        }
        foreach ($stages as $stage) {
            $origin = json_decode($stage->bukti_pemetaan ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            if ($reviews->whereIn('status', [ReviuStatus::TindakLanjutBelumSesuai->value, 'dalam_proses_tindak_lanjut_direksi'])
                ->contains('id', $origin['review_id'] ?? null)) {
                $candidateIds->push($stage->id);
            }
        }
        $candidates = $stages->whereIn('id', $candidateIds->filter());
        $latest = $candidates->sortBy(fn ($stage) => $stage->nomor_putaran ?? -1)->last() ?? $initial;
        if ($latest === null || $decision === null || (int) $decision->tahap_id !== (int) $latest->id || $hasUnmapped
            || $candidates->contains(fn ($stage) => $stage->nomor_putaran === null || $stage->status_pemetaan !== 'terpetakan')) {
            return $latest?->id;
        }

        // A historical revision has no attributable successor. Open a stage only for the butir with that decision.
        $timestamp = $decision->updated_at ?? $decision->created_at;
        $roundId = $db->table('tb_surat_putaran')->insertGetId([
            'record_id' => $record->id, 'nomor_putaran' => ((int) $db->table('tb_surat_putaran')->where('record_id', $record->id)->max('nomor_putaran')) + 1,
            'opened_at' => $timestamp, 'created_by' => $decision->updated_by, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $db->table('tb_surat_tahap')->insertGetId([
            'record_id' => $record->id, 'butir_snp_id' => $butir->id, 'putaran_asal_id' => $roundId,
            'tahap_proses' => TahapProses::TindakLanjut->value, 'nomor_putaran' => $candidates->where('tahap_proses', TahapProses::TindakLanjut->value)->count() + 1,
            'kunci_asal' => 'reviu:'.$decision->id, 'asal_pemetaan' => 'historis',
            'bukti_pemetaan' => json_encode(['review_id' => $decision->id, 'kompilasi_id' => $decision->kompilasi_id, 'tahap_sebelumnya_id' => $latest->id], JSON_THROW_ON_ERROR),
            'mulai_at' => $timestamp, 'created_by' => $decision->updated_by, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $db = DB::connection('mysql_snp');
        if ($db->table('tb_surat_tahap')->where('butir_snp_id', '>', 0)->exists()
            || $db->table('tb_butir_snp')->whereNotNull('closed_review_id')->exists()
            || $db->table('tb_record')->whereNotNull('snp_alur_lama')->exists()) {
            throw new RuntimeException('Riwayat SNP per butir sudah dipetakan dan harus dipertahankan.');
        }
        $schema = $db->getSchemaBuilder();
        $schema->table('tb_surat_tahap', fn (Blueprint $table) => $table->unique(
            ['record_id', 'tahap_proses', 'nomor_putaran'], 'surat_tahap_nomor_unique',
        ));
        $schema->table('tb_surat_tahap', function (Blueprint $table): void {
            $table->dropUnique('snp_tahap_butir_nomor_unique');
            $table->dropColumn('butir_snp_id');
        });
        $schema->table('tb_butir_snp', fn (Blueprint $table) => $table->dropConstrainedForeignId('tahap_aktif_id'));
        $schema->table('tb_butir_snp', function (Blueprint $table): void {
            $table->dropIndex(['closed_review_id']);
            $table->dropColumn(['closed_review_id', 'closed_at']);
        });
        $schema->table('tb_record', fn (Blueprint $table) => $table->dropColumn('snp_alur_lama'));
        if ($schema->hasColumn('tb_arsip_snp', 'status')) {
            $schema->table('tb_arsip_snp', function (Blueprint $table): void {
                $table->dropIndex(['status']);
                $table->dropColumn('status');
            });
        }
    }
};
