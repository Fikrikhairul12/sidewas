<x-app-layout>
    @php
        $states = [
            'selesai' => 'Selesai',
            'reviu' => 'Reviu Dewas',
            ...($counts['kompilasi'] > 0 ? ['kompilasi' => 'Kompilasi'] : []),
            'direksi' => 'TL Direksi',
            'tidak_dapat' => 'Tidak dapat ditindaklanjuti',
        ];
        $processKeys = array_intersect_key($states, array_flip(['reviu', 'kompilasi', 'direksi']));
        $process = fn (array $row): int => $row['reviu'] + $row['kompilasi'] + $row['direksi'];
        $items = fn (array $row): int => array_sum(array_intersect_key($row, $states));
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $pendingCount = $pending->count();
    @endphp

    <div class="snp-dashboard-heading">
        <h1>Dashboard SNP Dewas</h1>
        <form method="GET" action="{{ route('snp.dashboard') }}" class="snp-period">
            <label for="snp-period">Periode Dewas</label>
            <select id="snp-period" name="periode_dewas">
                <option value="">Semua periode</option>
                @foreach ($periods as $value => $label)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit">Terapkan</button>
        </form>
    </div>

    <div class="snp-dashboard-overview">
        <section class="snp-card snp-response" aria-labelledby="snp-response-title">
            <h2 id="snp-response-title">Tanggapan awal Direksi</h2>
            <p class="snp-kpi">
                <strong>{{ $number($responded) }}</strong>
                <span>dari {{ $number($counts['surat']) }} surat</span>
            </p>
            @if ($counts['surat'] > 0 && $counts['surat'] <= 144)
                <div class="snp-response-dots" aria-hidden="true">
                    @for ($index = 0; $index < $counts['surat']; $index++)
                        <i @class(['snp-dot-pending' => $index >= $responded])></i>
                    @endfor
                </div>
            @elseif ($counts['surat'] > 0)
                <div class="snp-stack snp-response-scale" aria-hidden="true">
                    <span style="--share: {{ $responded }}; --segment: var(--snp-reviu)"></span>
                    <span style="--share: {{ $pendingCount }}; --segment: var(--snp-direksi)"></span>
                </div>
            @endif

            @if ($pendingCount > 0)
                <details class="snp-pending">
                    <summary>Lihat {{ $number($pendingCount) }} surat tanpa tanggapan awal
                        @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'snp-chevron'])
                    </summary>
                    <ul>
                        @foreach ($pending as $letter)
                            <li>
                                <a href="{{ route('snp.perekaman', ['keyword' => $letter->id_snp]) }}">{{ $letter->nomor_surat }}</a>
                                <p>{{ $letter->perihal_surat }}</p>
                                @if ($letter->tanggal_surat)
                                    <time datetime="{{ $letter->tanggal_surat->toDateString() }}">{{ $letter->tanggal_surat->translatedFormat('j M Y') }}</time>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @else
                <p class="snp-muted">{{ $counts['surat'] > 0 ? 'Semua surat telah memiliki tanggapan awal.' : 'Belum ada surat terbit pada periode ini.' }}</p>
            @endif
            <p class="snp-response-note">Dihitung dari surat dengan minimal satu tanggapan awal tercatat.</p>
        </section>

        <section class="snp-card" aria-labelledby="snp-status-title">
            <div class="snp-status-heading">
                <h2 id="snp-status-title">Status tindak lanjut butir SNP</h2>
                <span>{{ $number($items($counts)) }} butir</span>
            </div>
            @include('layouts.snp.dashboard-stack', ['row' => $counts])
            <dl class="snp-status-list">
                <div>
                    <dt><i style="--segment: var(--snp-selesai)"></i>Selesai</dt>
                    <dd>{{ $number($counts['selesai']) }}</dd>
                </div>
                <div>
                    <dt><i style="--segment: var(--snp-proses)"></i>Proses</dt>
                    <dd>{{ $number($process($counts)) }}</dd>
                </div>
                @foreach ($processKeys as $key => $label)
                    <div class="snp-status-sub">
                        <dt><i style="--segment: var(--snp-{{ $key }})"></i>{{ $label }}</dt>
                        <dd>{{ $number($counts[$key]) }}</dd>
                    </div>
                @endforeach
                <div>
                    <dt><i style="--segment: var(--snp-tidak_dapat)"></i>Tidak dapat ditindaklanjuti</dt>
                    <dd>{{ $number($counts['tidak_dapat']) }}</dd>
                </div>
            </dl>
        </section>
    </div>

    @include('layouts.snp.dashboard-recap', [
        'key' => 'komite',
        'title' => 'Rekap Status Tindak Lanjut SNP per Komite',
        'description' => 'Persentase butir selesai di tiap komite Dewan Pengawas.',
        'icon' => 'users',
        'rows' => $committees,
        'group' => 'Komite Dewas',
    ])
    @include('layouts.snp.dashboard-recap', [
        'key' => 'tahun',
        'title' => 'Rekap Status Tindak Lanjut SNP per Tahun',
        'description' => 'Jumlah butir dan komposisi status menurut tahun terbit surat.',
        'icon' => 'statistics',
        'rows' => $years,
        'group' => 'Tahun terbit',
    ])
</x-app-layout>
