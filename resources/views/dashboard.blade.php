<x-app-layout>
    @php
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $percent = fn (float $value): string => number_format($value, 1, ',', '.').'%';
        $loadedAt = $lastUpdatedAt ? \Illuminate\Support\Carbon::parse($lastUpdatedAt, 'Asia/Jakarta') : now('Asia/Jakarta');
        $today = now('Asia/Jakarta')->locale('id');
    @endphp

    <div class="statistics-dashboard" lang="id" data-statistics-dashboard>
        <header class="statistics-dashboard__surface statistics-dashboard__welcome" data-statistics-welcome>
            <img class="statistics-dashboard__welcome-logo" src="{{ Vite::asset('resources/js/kunjungan/logo-sidewas.png') }}"
                alt="SIDEWAS" width="612" height="242">
            <div class="statistics-dashboard__welcome-copy" data-statistics-welcome-copy>
                <p class="statistics-dashboard__welcome-label">SISTEM INFORMASI DEWAN PENGAWAS</p>
                <h1>Selamat Datang</h1>
                <p class="statistics-dashboard__welcome-description">Pantau perkembangan surat, tindak lanjut, dan aktivitas pengawasan dalam satu sistem yang terintegrasi.</p>
                <p class="statistics-dashboard__welcome-date">
                    @include('layouts.sidebar-icon', ['icon' => 'calendar', 'iconClass' => 'h-4 w-4'])
                    <time datetime="{{ $today->toDateString() }}">{{ $today->translatedFormat('l, j F Y') }}</time>
                </p>
            </div>
        </header>

        <header class="statistics-dashboard__heading" data-statistics-reveal>
            <div>
                <h2>Statistik Pengawasan</h2>
                <p class="statistics-dashboard__subtitle">Ringkasan perkembangan aktivitas pengawasan.</p>
                <p class="statistics-dashboard__timestamp">
                    <span>{{ $lastUpdatedAt ? 'Pembaruan surat dan butir terakhir' : 'Data dimuat' }}</span>
                    <time datetime="{{ $loadedAt->toIso8601String() }}">{{ $loadedAt->locale('id')->translatedFormat('j F Y, H:i') }} WIB</time>
                </p>
            </div>
            @if ($allowedTypes->isNotEmpty())
                <a class="statistics-dashboard__button" href="{{ route('dashboard', $filterQuery) }}" data-statistics-action="refresh">
                    @include('layouts.sidebar-icon', ['icon' => 'refresh', 'iconClass' => 'h-4 w-4'])
                    Perbarui
                </a>
            @endif
        </header>

        @if ($allowedTypes->isEmpty())
            <p class="statistics-dashboard__surface statistics-dashboard__empty">Belum ada modul yang dapat Anda akses.</p>
        @else
            <details open class="statistics-dashboard__surface statistics-dashboard__filter-card" data-statistics-filter-panel data-statistics-reveal>
                <summary>
                    @include('layouts.sidebar-icon', ['icon' => 'filter', 'iconClass' => 'h-4 w-4'])
                    <span>Filter statistik</span>
                    @if ($filterQuery !== [])
                        <span class="statistics-dashboard__active-filters">{{ count($filterQuery) }} aktif</span>
                    @endif
                    @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'statistics-dashboard__filter-chevron h-4 w-4'])
                </summary>

                <form method="GET" action="{{ route('dashboard') }}" class="statistics-dashboard__filters" aria-label="Filter statistik" data-statistics-filters>
                    <label>
                        Modul
                        <select name="jenis_rapat">
                            <option value="">Semua modul</option>
                            @foreach ($allowedTypes as $code => $label)
                                <option value="{{ $code }}" @selected($filters['jenis_rapat'] === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Bulan surat
                        <select name="interval_bulan">
                            @foreach ($intervalOptions as $value => $label)
                                <option value="{{ $value }}" @selected($filters['interval_bulan'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($workflows->has('surat'))
                        <label>
                            Status surat
                            <select name="status_surat">
                                <option value="">Semua status surat</option>
                                @foreach ($letterOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['status_surat'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    @if ($workflows->has('butir'))
                        <label>
                            Status butir
                            <select name="status_butir">
                                <option value="">Semua status butir</option>
                                @foreach ($itemOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['status_butir'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label>
                        Unit kerja
                        <select name="unit_kerja_id">
                            <option value="">Semua unit</option>
                            @foreach ($unitKerjas as $unitKerja)
                                <option value="{{ $unitKerja->id }}" @selected($filters['unit_kerja_id'] === $unitKerja->id)>
                                    {{ $unitKerja->kode_unit ? $unitKerja->kode_unit.' · ' : '' }}{{ $unitKerja->nama_unit }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <div class="statistics-dashboard__filter-actions">
                        <a href="{{ route('dashboard') }}" class="statistics-dashboard__button" data-statistics-action="reset">Reset</a>
                        <button type="submit" class="statistics-dashboard__button statistics-dashboard__button--primary" data-statistics-action="apply">Terapkan</button>
                    </div>
                </form>
            </details>

            <p class="sr-only" role="status" data-statistics-live></p>
            <p class="statistics-dashboard__error" role="alert" data-statistics-error hidden>Statistik gagal dimuat. Coba terapkan filter atau perbarui data kembali.</p>

            <div class="statistics-dashboard__results" data-statistics-results aria-busy="false">
                <div class="statistics-dashboard__loading" data-statistics-loading aria-hidden="true" hidden>
                    <span></span><span></span><span></span>
                </div>

                @foreach ($sections as $workflow => $section)
                    @include('dashboard.workflow', ['types' => $workflows[$workflow]])
                @endforeach

                @include('dashboard.attention')
                @include('dashboard.activities')
            </div>
        @endif
    </div>
</x-app-layout>
