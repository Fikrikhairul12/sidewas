<section class="snp-perekaman-card__dates">
    <h2>Jatuh Tempo</h2>
    @if ($isArsip)
        @if ($dates)
            <p class="font-semibold">{{ $dates['label'] }}</p>
            <dl class="snp-perekaman-card__fields">
                <dt>Mulai</dt>
                <dd>{{ $dates['mulai'] ?? '-' }}</dd>
                <dt>Batas</dt>
                <dd>{{ $dates['batas'] }}</dd>
            </dl>
        @else
            <p>Belum ada tanggal tanggapan awal tercatat.</p>
        @endif

        @php
            $archiveDates = collect($detailRecordPayload['butirs'])->flatMap(fn ($butir) => collect($butir['putaran'])
                ->filter(fn ($round) => $round['mulai'] || $round['batas'])
                ->map(fn ($round) => $round + ['butir' => $butir['id_butir_snp']]));
        @endphp
        @if ($archiveDates->isNotEmpty())
            <details class="mt-2">
                <summary class="snp-workflow-link cursor-pointer">Riwayat tanggal</summary>
                <ul class="mt-2 space-y-2">
                    @foreach ($archiveDates as $round)
                        <li>
                            <p class="font-semibold">{{ $round['label'] }} · {{ $round['butir'] }}</p>
                            <dl class="snp-perekaman-card__fields">
                                <dt>Mulai</dt>
                                <dd>{{ $round['mulai'] ?? '-' }}</dd>
                                <dt>Batas</dt>
                                <dd>{{ $round['batas'] ?? '-' }}</dd>
                            </dl>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    @elseif ($dates)
        <x-surat-tenggat :record="$record" :presentation="$dates" :show-remaining="true" />
    @else
        <dl class="snp-perekaman-card__fields">
            <dt>Mulai</dt>
            <dd>{{ $record->tanggal_surat?->format('d/m/Y') ?? '-' }}</dd>
            <dt>Batas</dt>
            <dd>{{ $record->jth_tempo?->format('d/m/Y') ?? '-' }}</dd>
        </dl>
    @endif

    <dl class="snp-perekaman-card__fields snp-perekaman-card__date-meta">
        @if ($detailRecordPayload['batas_status_awal'] ?? null)
            <dt>Batas pencatatan butir</dt>
            <dd>{{ $detailRecordPayload['batas_status_awal'] }} (14 hari kalender)</dd>
        @endif
        <dt>Diinput oleh</dt>
        <dd>{{ $record->creator?->name ?? '-' }}</dd>
    </dl>
</section>
