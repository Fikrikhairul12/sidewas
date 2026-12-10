@props([
    'total', 'complete', 'label', 'completedLabel', 'remainingLabel', 'pendingLabel',
    'hasProgress' => null, 'completeLabel' => 'Selesai', 'emptyLabel' => 'Tidak ada butir relevan',
])

@php
    $remaining = $total - $complete;
    $percent = $total ? (int) floor($complete * 100 / $total) : 0;
    [$status, $statusLabel] = match (true) {
        $total === 0 => ['empty', $emptyLabel],
        $remaining === 0 => ['complete', $completeLabel],
        $hasProgress ?? ($complete > 0) => ['in-progress', 'Dalam Proses'],
        default => ['pending', $pendingLabel],
    };
@endphp

<span class="snp-surat-card__progress" data-snp-surat-progress="{{ $status }}">
    @if ($total)
        <span class="snp-surat-card__progress-top">
            <span>{{ $complete }} dari {{ $total }} {{ $completedLabel }}</span>
            <strong>{{ $percent }}%</strong>
        </span>
        <span class="snp-surat-card__track" role="progressbar" aria-label="{{ $label }}"
            aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"
            aria-valuetext="{{ $complete }} dari {{ $total }} {{ $completedLabel }}, {{ $remaining }} {{ $remainingLabel }}"
            style="--snp-progress: {{ $percent }}%"></span>
        <span class="snp-surat-card__progress-meta">
            <span>{{ $remaining }} {{ $remainingLabel }}</span>
            <span class="snp-surat-card__progress-status">{{ $statusLabel }}</span>
        </span>
    @else
        <span class="snp-surat-card__progress-status">{{ $statusLabel }}</span>
    @endif
</span>
