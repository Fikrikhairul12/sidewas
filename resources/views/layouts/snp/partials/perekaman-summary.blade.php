@php
    $metrics = [
        'total' => ['Total Perekaman', 'document'],
        'draft' => ['Draft', 'file'],
        'proses' => ['Dalam Proses', 'clock'],
        'selesai' => ['Selesai', 'check'],
        'terlambat_tindak_lanjut' => ['Tindak Lanjut Terlambat', 'bell'],
    ];
    $otherStatuses = collect($statistik)->except(array_keys($metrics))->filter(fn ($count) => $count > 0)
        ->map(fn ($count, $status) => $count.' '.(filled($status) ? \App\Enums\SuratStatus::labelFor($status) : 'tanpa status'));
@endphp

<section aria-label="Ringkasan perekaman">
    <dl class="snp-perekaman-metrics">
        @foreach ($metrics as $key => [$label, $icon])
            @php($count = $statistik[$key] ?? 0)
            <div class="snp-perekaman-metric" data-surat-statistic="{{ $key }}">
                <dt>
                    <span class="snp-perekaman-metric__icon" aria-hidden="true">
                        @include('layouts.sidebar-icon', ['icon' => $icon, 'iconClass' => 'h-4 w-4'])
                    </span>
                    {{ $label }}
                </dt>
                <dd>
                    <span class="sr-only">{{ number_format($count, 0, ',', '.') }}</span>
                    <span aria-hidden="true" data-snp-summary-value="{{ $count }}">{{ number_format($count, 0, ',', '.') }}</span>
                </dd>
            </div>
        @endforeach
    </dl>
    @if ($archiveCount || $otherStatuses->isNotEmpty())
        <p class="snp-perekaman-summary-note">
            @if ($archiveCount)
                Total mencakup {{ $archiveCount }} surat arsip. Rincian status menghitung surat aktif.
            @endif
            @if ($otherStatuses->isNotEmpty())
                Status lain pada surat aktif mencakup {{ $otherStatuses->join(', ', ' dan ') }}.
            @endif
        </p>
    @endif
</section>
