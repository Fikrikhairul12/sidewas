@props(['items', 'unitIds', 'followUp' => false])

@php
    $relevant = 0;
    $complete = 0;
    $hasResponse = false;
    $hasActiveRound = false;
    foreach ($items as ['butir' => $butir, 'state' => $state]) {
        $history = collect($state['history']);
        $current = $history->firstWhere('is_current', true);
        if ($followUp && (! $state['is_current'] || $current === null || $current['read_only'])) {
            continue;
        }

        $stage = $current ?? $history->first();
        $hasActiveRound = true;
        $stageAssignments = $followUp
            ? ($butir->record->tahapanProses->firstWhere('id', $stage['id'])?->penugasan_unit[$butir->id_butir_snp] ?? null)
            : null;
        $assigned = $stageAssignments === null
            ? $butir->butirPics->whereIn('jenis_pic', ['utama', 'pendukung'])->whereNotNull('unit_kerja_id')->pluck('unit_kerja_id')
            : collect($stageAssignments)->pluck('id');
        $assigned = $assigned->map(fn ($id): int => (int) $id)->unique();
        $units = $unitIds === null ? $assigned : $assigned->intersect($unitIds);
        if ($units->isEmpty()) {
            continue;
        }

        $answered = collect($stage['items'] ?? [])->pluck('unit_id')->filter();
        $relevant++;
        $hasResponse = $hasResponse || $units->intersect($answered)->isNotEmpty();
        $complete += (int) $units->diff($answered)->isEmpty();
    }
@endphp

<x-snp-surat-progress :total="$relevant" :complete="$complete" :has-progress="$hasResponse"
    :label="$followUp ? 'Progres pengisian putaran aktif yang ditampilkan' : 'Progres tanggapan butir yang ditampilkan'"
    :completed-label="$followUp ? 'butir terisi' : 'butir ditanggapi'" remaining-label="belum lengkap"
    :pending-label="$followUp ? 'Belum Diisi' : 'Belum Ditanggapi'" :complete-label="$followUp ? 'Isian Lengkap' : 'Selesai'"
    :empty-label="$followUp && ! $hasActiveRound ? 'Tidak ada putaran aktif' : 'Tidak ada butir relevan'" />
