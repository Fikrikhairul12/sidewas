@props(['items', 'unitIds'])

@php
    $relevant = 0;
    $complete = 0;
    $hasResponse = false;
    foreach ($items as ['butir' => $butir, 'state' => $state]) {
        $assigned = $butir->butirPics->whereIn('jenis_pic', ['utama', 'pendukung'])->whereNotNull('unit_kerja_id')
            ->pluck('unit_kerja_id')->map(fn ($id): int => (int) $id)->unique();
        $units = $unitIds === null ? $assigned : $assigned->intersect($unitIds);
        if ($units->isEmpty()) {
            continue;
        }

        $history = collect($state['history']);
        $stage = $history->firstWhere('is_current', true) ?? $history->first();
        $answered = collect($stage['items'] ?? [])->pluck('unit_id')->filter();
        $relevant++;
        $hasResponse = $hasResponse || $units->intersect($answered)->isNotEmpty();
        $complete += (int) $units->diff($answered)->isEmpty();
    }
@endphp

<x-snp-surat-progress :total="$relevant" :complete="$complete" :has-progress="$hasResponse"
    label="Progres tanggapan butir yang ditampilkan" completed-label="butir ditanggapi"
    remaining-label="belum lengkap" pending-label="Belum Ditanggapi" />
