<x-kunjungan.layout title="Dashboard Kunjungan">
    @php
        $user = auth()->user();
        $canViewAll = $user->canViewAllVisits();
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $maxMonthlyCount = max(1, ...$chartData);
        $year = now()->startOfYear();
    @endphp

    <x-page-header title="Monitoring Kunjungan Kerja"
        :description="$canViewAll ? 'Pantau jadwal, sebaran unit kerja, dan kelengkapan laporan kunjungan.' : 'Pantau jadwal, sebaran, dan laporan kunjungan yang Anda ikuti.'">
        @can('create', \App\Models\Kunjungan\Visit::class)
            <x-slot:actions>
                <a class="btn btn-primary" href="{{ route('kunjungan.visits.create') }}">
                    <span aria-hidden="true">+</span> Ajukan Kunjungan
                </a>
            </x-slot:actions>
        @endcan
    </x-page-header>

    <section class="overview-grid" aria-label="Ringkasan kunjungan">
        <article class="card overview-card overview-trend">
            <div class="overview-heading">
                <h2>{{ $canViewAll ? 'Total Kunjungan' : 'Total Kunjungan Saya' }}</h2>
                <a class="text-link" href="{{ route('kunjungan.visits.index') }}">Lihat daftar <span aria-hidden="true">&rarr;</span></a>
            </div>
            <p class="overview-number">{{ number_format($stats['total'], 0, ',', '.') }}</p>
            <div class="overview-caption">
                <span>Tren jadwal bulanan</span>
                <span class="period-label">{{ $year->year }}</span>
            </div>
            <div class="monthly-chart" aria-label="Jumlah kunjungan per bulan pada {{ $year->year }}">
                @foreach ($chartData as $index => $count)
                    @php
                        $month = $year->copy()->addMonths($index);
                        $monthlyList = route('kunjungan.visits.index', [
                            'date_from' => $month->toDateString(),
                            'date_to' => $month->copy()->endOfMonth()->toDateString(),
                        ]);
                    @endphp
                    <a href="{{ $monthlyList }}" class="month-column"
                        aria-label="{{ $month->translatedFormat('F Y') }}, {{ $count }} kunjungan pada grafik. Buka daftar."
                        title="{{ $month->translatedFormat('F Y') }} · {{ $count }} kunjungan">
                        <span class="month-track" aria-hidden="true">
                            <span class="month-bar {{ $count ? '' : 'empty' }}" style="--bar-height: {{ round($count / $maxMonthlyCount * 100, 2) }}%"></span>
                        </span>
                        <span aria-hidden="true">{{ $months[$index] }}</span>
                    </a>
                @endforeach
            </div>
        </article>

        <article class="card overview-card">
            <div class="overview-heading">
                <h2>Kunjungan Bulan Ini</h2>
                <span class="period-label">{{ now()->translatedFormat('M Y') }}</span>
            </div>
            <p class="overview-number">{{ number_format($stats['month'], 0, ',', '.') }}</p>
            <div class="overview-links">
                <a href="{{ route('kunjungan.visits.index', [
                    'date_from' => now()->startOfMonth()->toDateString(),
                    'date_to' => now()->endOfMonth()->toDateString(),
                ]) }}">
                    Daftar bulan ini <span aria-hidden="true">&rsaquo;</span>
                </a>
                @if ($canViewAll)
                    <a href="{{ route('kunjungan.visits.index', ['status' => 'ONGOING']) }}">
                        Sedang berlangsung <span><strong>{{ $stats['ongoing'] }}</strong> <span aria-hidden="true">&rsaquo;</span></span>
                    </a>
                @else
                    <a href="{{ route('kunjungan.calendar') }}">
                        Kunjungan mendatang <span><strong>{{ $stats['upcoming'] }}</strong> <span aria-hidden="true">&rsaquo;</span></span>
                    </a>
                @endif
                @if ($user->canModerateKunjungan())
                    <a href="{{ route('kunjungan.visits.index', ['status' => 'PENDING']) }}">
                        Rencana menunggu persetujuan <span><strong>{{ $stats['pending'] }}</strong> <span aria-hidden="true">&rsaquo;</span></span>
                    </a>
                @endif
            </div>
        </article>

        <article class="card overview-card overview-reports">
            <div class="overview-heading">
                <h2>Kelengkapan Laporan</h2>
            </div>
            @if ($reportHealth['required'] > 0)
                <p class="overview-number">{{ $reportHealth['percentage'] }}<small>%</small></p>
                <div class="report-progress" role="progressbar" aria-label="Persentase laporan disetujui"
                    aria-valuenow="{{ $reportHealth['percentage'] }}" aria-valuemin="0" aria-valuemax="100">
                    <span style="width: {{ $reportHealth['percentage'] }}%"></span>
                </div>
                <p class="overview-caption">{{ $reportHealth['approved'] }} dari {{ $reportHealth['required'] }} laporan disetujui</p>
            @else
                <p class="overview-number">0</p>
                <p class="overview-caption">Belum ada laporan yang wajib dilengkapi.</p>
            @endif
            <div class="overview-links">
                <a href="{{ route('kunjungan.visits.index', ['status' => 'WAITING_REPORT']) }}">
                    Dalam proses pelaporan <span><strong>{{ $stats['waiting_report'] }}</strong> <span aria-hidden="true">&rsaquo;</span></span>
                </a>
                <a href="{{ route('kunjungan.visits.index', ['status' => 'COMPLETED']) }}">
                    Kunjungan selesai <span><strong>{{ $stats['completed'] }}</strong> <span aria-hidden="true">&rsaquo;</span></span>
                </a>
            </div>
        </article>
    </section>

    <x-kunjungan.visit-map :markers="$markers" preview />

    @if ($reportHealth['actionable'] > 0)
        <section class="card section-card report-tasks" aria-labelledby="report-tasks-title">
            <div class="section-heading">
                <div>
                    <h2 id="report-tasks-title">Laporan perlu ditindaklanjuti</h2>
                    <p>{{ $reportHealth['missing'] }} perlu diunggah · {{ $reportHealth['rejected'] }} perlu diperbaiki</p>
                </div>
                <a class="text-link" href="{{ route('kunjungan.visits.index', ['status' => 'WAITING_REPORT']) }}">Lihat semua</a>
            </div>
            <div class="report-task-list">
                @foreach ($outstandingReports as $reportVisit)
                    <a href="{{ route('kunjungan.visits.show', $reportVisit) }}">
                        <strong>{{ $reportVisit->title }}</strong>
                        <span>
                            @can('uploadReport', $reportVisit)
                                {{ $reportVisit->currentReport ? 'Perbaiki laporan' : 'Unggah laporan' }}
                            @else
                                Lihat detail
                            @endcan
                            &rarr;
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="dashboard-grid">
        <section class="card section-card">
            <div class="section-heading">
                <div>
                    <h2>Kunjungan Terdekat</h2>
                    <p>Agenda berikutnya yang sudah disetujui.</p>
                </div>
                <a class="text-link" href="{{ route('kunjungan.calendar') }}">Buka Kalender</a>
            </div>
            @if ($upcomingVisit)
                <div class="upcoming-highlight">
                    <div class="visit-number">{{ $upcomingVisit->visit_number }}</div>
                    <h3>{{ $upcomingVisit->title }}</h3>
                    <p>
                        {{ $upcomingVisit->start_at->translatedFormat('d M Y') }}
                        @unless ($upcomingVisit->start_at->isSameDay($upcomingVisit->end_at))
                            s.d. {{ $upcomingVisit->end_at->translatedFormat('d M Y') }}
                        @endunless
                    </p>
                    <p>{{ $upcomingVisit->destination_list->first()?->nama_unit_kerja }}{{ $upcomingVisit->destination_list->count() > 1 ? ' +'.($upcomingVisit->destination_list->count() - 1).' lokasi' : '' }}</p>
                    <p>{{ $upcomingVisit->picUnitKerja?->nama_unit }} · {{ $upcomingVisit->participants_count }} peserta</p>
                    <div class="upcoming-actions">
                        <x-status-badge :status="$upcomingVisit->status" />
                        <a class="btn btn-primary btn-sm" href="{{ route('kunjungan.visits.show', $upcomingVisit) }}">Lihat Detail</a>
                    </div>
                </div>
            @else
                <x-empty-state title="Belum ada kunjungan mendatang." description="Rencana yang sudah dijadwalkan akan tampil di sini." />
            @endif
        </section>

        <section class="card section-card">
            <div class="section-heading">
                <h2>{{ $canViewAll ? 'Kunjungan Terbaru' : 'Riwayat Terbaru' }}</h2>
                <a class="text-link" href="{{ route('kunjungan.visits.index') }}">Lihat Semua</a>
            </div>
            <div class="visit-mini-list">
                @forelse ($recentVisits as $visit)
                    <x-visit-card :visit="$visit" />
                @empty
                    <x-empty-state />
                @endforelse
            </div>
        </section>
    </div>
</x-kunjungan.layout>
