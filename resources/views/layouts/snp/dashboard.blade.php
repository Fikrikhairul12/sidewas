<x-app-layout>
    @php
        $states = \App\Services\SnpDashboard::LABELS;
        if ($counts['kompilasi'] === 0) { unset($states['kompilasi']); }
        $processKeys = array_intersect_key($states, array_flip(\App\Services\SnpDashboard::IN_PROGRESS));
        $process = fn (array $row): int => $row['reviu'] + $row['kompilasi'] + $row['direksi'];
        $items = fn (array $row): int => array_sum(array_intersect_key($row, $states));
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $pendingCount = $pending->count();
        $total = $items($counts);
        $openTotal = $process($counts);
        $loadedAt = now('Asia/Jakarta')->locale('id');
        $greeting = match (true) {
            $loadedAt->hour < 11 => 'Selamat pagi',
            $loadedAt->hour < 15 => 'Selamat siang',
            $loadedAt->hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    @endphp

    <x-slot:sectionNavigation>
        <nav class="snp-section-nav" aria-label="Bagian dashboard" data-snp-section-nav>
            <div class="workspace-container snp-section-links">
                <div class="snp-section-tabs">
                    <a href="#ringkasan" aria-current="location">Ringkasan</a>
                    <a href="#komite">Per Komite</a>
                    <a href="#tahun">Per Tahun</a>
                    <a href="#area">Area Pengawasan</a>
                    <a href="#pic">Direktorat &amp; Unit PIC</a>
                </div>
                <a class="snp-refresh" href="{{ route('snp.dashboard', array_filter(['periode_dewas' => $period])) }}">
                    @include('layouts.sidebar-icon', ['icon' => 'refresh', 'iconClass' => 'h-4 w-4'])
                    Perbarui
                </a>
            </div>
        </nav>
    </x-slot:sectionNavigation>

    <section class="snp-dashboard-heading snp-anchor" id="ringkasan">
        <div>
            <h1>{{ $greeting }}, <span>{{ auth()->user()->name }}</span></h1>
            <p class="snp-muted">Data dimuat {{ $loadedAt->translatedFormat('j F Y, H:i') }} WIB</p>
        </div>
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
    </section>

    <div class="snp-dashboard-overview" data-snp-reveal>
        <section class="snp-card snp-hero" aria-labelledby="snp-hero-title">
            <div class="snp-hero-copy">
                <h2 id="snp-hero-title">Total butir SNP</h2>
                <p class="snp-hero-number" aria-label="{{ $number($total) }} butir SNP">
                    <span aria-hidden="true" data-snp-count="{{ $total }}">{{ $number($total) }}</span>
                </p>
                <p>dari {{ $number($counts['surat']) }} surat SNP Dewan Pengawas</p>
            </div>
            @include('layouts.snp.dashboard-donut', ['row' => $counts, 'class' => 'snp-hero-donut'])
        </section>

        <section class="snp-card snp-response" aria-labelledby="snp-response-title">
            <h2 id="snp-response-title">Tanggapan awal Direksi</h2>
            <p class="snp-kpi">
                <strong aria-label="{{ $number($responded) }}"><span aria-hidden="true" data-snp-count="{{ $responded }}">{{ $number($responded) }}</span></strong>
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
            </div>
            <div class="snp-status-bar">
                @if ($total > 0 && $openTotal / $total >= .16)
                    <div aria-hidden="true" class="snp-process-bracket" style="--start: {{ 100 * $counts['selesai'] / $total }}%; --width: {{ 100 * $openTotal / $total }}%">
                        <span>Proses {{ $number($openTotal) }}</span>
                    </div>
                @endif
                @include('layouts.snp.dashboard-stack', ['row' => $counts])
            </div>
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
    @include('layouts.snp.dashboard-area')
    @include('layouts.snp.dashboard-pic')
    @include('layouts.snp.dashboard-letter-dialog')
</x-app-layout>
