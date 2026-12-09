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

    $remaining = $relevant - $complete;
    $percent = $relevant ? (int) floor($complete * 100 / $relevant) : 0;
    [$status, $label] = match (true) {
        $relevant === 0 => ['empty', 'Tidak ada butir relevan'],
        $remaining === 0 => ['complete', 'Selesai'],
        $hasResponse => ['in-progress', 'Dalam Proses'],
        default => ['pending', 'Belum Ditanggapi'],
    };
@endphp

<span class="snp-tanggapan__progress" data-snp-tanggapan-progress="{{ $status }}">
    @if ($relevant)
        <span class="snp-tanggapan__progress-top">
            <span>{{ $complete }} dari {{ $relevant }} butir ditanggapi</span>
            <strong>{{ $percent }}%</strong>
        </span>
        <span class="snp-tanggapan__track" role="progressbar" aria-label="Progres tanggapan butir yang ditampilkan"
            aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"
            aria-valuetext="{{ $complete }} dari {{ $relevant }} butir ditanggapi, {{ $remaining }} belum lengkap"
            style="--snp-progress: {{ $percent }}%"></span>
        <span class="snp-tanggapan__progress-meta">
            <span>{{ $remaining }} belum lengkap</span>
            <span class="snp-tanggapan__progress-status">{{ $label }}</span>
        </span>
    @else
        <span class="snp-tanggapan__progress-status">{{ $label }}</span>
    @endif
</span>
