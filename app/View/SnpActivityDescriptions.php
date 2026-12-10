<?php

namespace App\View;

use App\Enums\TahapProses;
use App\Models\LogActivity;
use App\Models\SuratTahap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class SnpActivityDescriptions
{
    /**
     * @param  Collection<int, LogActivity>  $activities
     * @return array<int, string>
     */
    public static function fromLogs(Collection $activities): array
    {
        $logs = $activities->whereStrict('type_code', 'snp')->filter(fn (LogActivity $log): bool => filled($log->record_key));
        $stageIds = $logs->whereStrict('table_name', 'tb_tanggapan')->whereStrict('action', 'update_isian_tahap')
            ->pluck('new_values.tahap_id')->filter()->unique()->values();
        $stages = collect();
        if ($stageIds->isNotEmpty() && Schema::connection('mysql_snp')->hasTable('tb_surat_tahap')) {
            $stages = SuratTahap::on('mysql_snp')->whereKey($stageIds->all())->get(['id', 'tahap_proses'])->pluck('tahap_proses', 'id');
        }

        $descriptions = [];
        foreach ($logs as $log) {
            $stage = $stages->get(data_get($log->new_values, 'tahap_id') ?? 0);
            $phrase = self::activityPhrase($log, $stage);
            if ($phrase !== null) {
                $name = trim($log->user?->name ?? '') ?: 'Pengguna';
                $descriptions[$log->id] = "(SNP) {$name} {$phrase} untuk surat {$log->record_key}";
            }
        }

        return $descriptions;
    }

    private static function activityPhrase(LogActivity $log, ?TahapProses $stage): ?string
    {
        return match ($log->table_name) {
            'tb_tanggapan', 'tb_tindak_lanjut' => match ($log->action) {
                'create_isian_tahap', 'create' => 'mengisi '.self::unitInputSubject($log, $stage),
                'update_isian_tahap', 'update' => 'memperbarui '.self::unitInputSubject($log, $stage),
                default => null,
            },
            'tb_kompilasi' => match ($log->action) {
                'kompilasi_salinan_bahan', 'kompilasi_tanggapan_putaran' => filled($log->old_values) ? 'memperbarui kompilasi' : 'mengisi kompilasi',
                'kompilasi_tanggapan', 'kompilasi_tindak_lanjut' => 'mengisi kompilasi',
                default => null,
            },
            'tb_review' => match ($log->action) {
                'update_review_tahap', 'buka_tahap_tindak_lanjut', 'close_butir_tahap', 'close_surat_tahap',
                'update_review_putaran', 'update_review_tanggapan', 'update_review_tindak_lanjut' => filled(
                    data_get($log->old_values, 'review.hasil_review') ?? data_get($log->old_values, 'hasil_review')
                ) ? 'memperbarui reviu' : 'mengisi reviu',
                'koreksi_keputusan_reviu' => 'mengoreksi reviu',
                default => null,
            },
            default => null,
        };
    }

    private static function unitInputSubject(LogActivity $log, ?TahapProses $stage): string
    {
        return match (true) {
            $log->table_name === 'tb_tindak_lanjut', $stage === TahapProses::TindakLanjut => 'tindak lanjut',
            $log->action === 'update_isian_tahap' && $stage === null && filled(data_get($log->new_values, 'tahap_id')) => 'isian unit',
            default => 'tanggapan',
        };
    }
}
