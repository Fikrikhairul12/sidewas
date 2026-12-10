@php
    $isLetter = $workflow === 'surat';
    $unit = $isLetter ? 'surat' : 'butir';
    $distribution = $section['distribution'];
    $workflowTitle = $types->join(', ', $types->count() > 2 ? ', dan ' : ' dan ');
    $icons = ['snp' => 'document', 'djsn' => 'document', 'rawas' => 'cluster', 'ragab' => 'users', 'eksternal' => 'building'];
@endphp

<section class="statistics-dashboard__workflow" data-statistics-workflow="{{ $workflow }}" aria-labelledby="pengawasan-{{ $workflow }}">
    <header class="statistics-dashboard__section-heading" data-statistics-reveal>
        <span class="statistics-dashboard__icon">
            @include('layouts.sidebar-icon', ['icon' => $isLetter ? 'document' : 'cluster', 'iconClass' => 'h-5 w-5'])
        </span>
        <div>
            <h2 id="pengawasan-{{ $workflow }}">Pengawasan {{ $workflowTitle }}</h2>
            <p>{{ $isLetter ? 'Statistik berdasarkan status surat' : 'Statistik berdasarkan status tindak lanjut per butir' }}</p>
        </div>
    </header>

    @if ($section['modules']->isEmpty())
        <p class="statistics-dashboard__surface statistics-dashboard__empty">Tidak ada modul dalam bagian ini yang cocok dengan pilihan modul.</p>
    @else
        <div class="statistics-dashboard__overview">
            <div class="statistics-dashboard__hero" data-statistics-reveal>
                <div>
                    <h3>{{ $isLetter ? 'Total Surat Pengawasan' : 'Total Butir Pengawasan' }}</h3>
                    <p class="statistics-dashboard__hero-number" data-statistics-total="{{ $section['total'] }}">@include('dashboard.number', ['counter' => "$workflow:total", 'value' => $section['total']])</p>
                    <p class="statistics-dashboard__hero-detail">
                        @include('dashboard.number', ['counter' => "$workflow:secondary", 'value' => $isLetter ? $section['items'] : $section['letters']]) {{ $isLetter ? 'butir' : 'surat' }} tercatat
                    </p>
                    @if ($section['overdue_items'] > 0)
                        <p class="statistics-dashboard__hero-overdue">@include('dashboard.number', ['counter' => "$workflow:overdue", 'value' => $section['overdue_items']]) butir lewat tenggat</p>
                    @endif
                </div>
                @include('dashboard.donut', [
                    'donutKey' => "$workflow:summary",
                    'donutTotal' => $section['total'],
                    'donutProgress' => $section['progress'],
                    'donutCounts' => $distribution->map(fn (array $status): int => $status['count'])->all(),
                    'hero' => true,
                ])
            </div>

            <dl class="statistics-dashboard__metrics" style="--statistics-metric-columns: {{ count($section['metrics']) }}">
                @foreach ($section['metrics'] as $code => $metric)
                    <div class="statistics-dashboard__surface statistics-dashboard__metric" data-metric="{{ $code }}" data-statistics-reveal style="--status-color: {{ $metric['color'] }}">
                        <dt>
                            <span class="statistics-dashboard__metric-icon" aria-hidden="true">
                                @include('layouts.sidebar-icon', ['icon' => $metric['icon'], 'iconClass' => 'h-4 w-4'])
                            </span>
                            {{ $metric['label'] }}
                        </dt>
                        <dd>@include('dashboard.number', ['counter' => "$workflow:metric:$code", 'value' => $metric['count']])</dd>
                        @if ($code === 'selesai' && $section['unable_to_follow_up'] > 0)
                            <dd class="statistics-dashboard__metric-note">Termasuk {{ $number($section['unable_to_follow_up']) }} surat tidak dapat ditindaklanjuti.</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        </div>

        <section aria-labelledby="rekap-{{ $workflow }}" class="statistics-dashboard__recap">
            <h3 id="rekap-{{ $workflow }}" data-statistics-reveal>Rekap Status per Modul</h3>
            <div class="statistics-dashboard__module-grid" data-workflow="{{ $workflow }}" data-count="{{ $section['modules']->count() }}">
                @foreach ($section['modules'] as $code => $module)
                    @php
                        $moduleTotal = $module[$section['total_field']];
                        $moduleCounts = $module[$section['status_field']];
                        $moduleQuery = array_replace($filterQuery, ['jenis_rapat' => $code]);
                        $moduleSelected = $filters['jenis_rapat'] === $code;
                        if ($moduleSelected) {
                            unset($moduleQuery['jenis_rapat']);
                        }
                    @endphp
                    <article class="statistics-dashboard__module" data-module="{{ $code }}" data-statistics-reveal>
                        <div class="statistics-dashboard__module-heading">
                            <span class="statistics-dashboard__icon">
                                @include('layouts.sidebar-icon', ['icon' => $icons[$code], 'iconClass' => 'h-4 w-4'])
                            </span>
                            <h4>{{ $module['label'] }}</h4>
                            <a href="{{ route('dashboard', $moduleQuery) }}"
                                aria-label="{{ $moduleSelected ? 'Tampilkan semua modul' : 'Lihat statistik modul '.$module['label'] }}"
                                class="statistics-dashboard__module-link">
                                {{ $moduleSelected ? 'Semua modul' : 'Lihat Modul' }}
                                <span aria-hidden="true">→</span>
                            </a>
                        </div>

                        <div class="statistics-dashboard__module-summary">
                            @include('dashboard.donut', [
                                'donutKey' => "module:$code",
                                'donutTotal' => $moduleTotal,
                                'donutProgress' => $moduleTotal > 0 ? $module['progress'] : null,
                                'donutCounts' => $moduleCounts,
                                'hero' => false,
                            ])
                            <div class="statistics-dashboard__module-totals">
                                <p><strong>@include('dashboard.number', ['counter' => "module:$code:surat", 'value' => $module['total_surat']])</strong> surat</p>
                                <p><strong>@include('dashboard.number', ['counter' => "module:$code:butir", 'value' => $module['total_butir']])</strong> butir</p>
                            </div>
                        </div>

                        @if ($moduleTotal > 0)
                            <div class="statistics-dashboard__progress-track" data-statistics-progress="{{ $code }}" data-statistics-value="{{ $module['progress'] }}">
                                <progress class="statistics-dashboard__progress" max="100" value="{{ $module['progress'] }}"
                                    aria-label="Penyelesaian {{ $module['label'] }}">{{ $percent($module['progress']) }}</progress>
                                <span class="statistics-dashboard__progress-motion" aria-hidden="true"></span>
                            </div>
                            <dl class="statistics-dashboard__module-status">
                                @foreach ($distribution as $status => $config)
                                    <div>
                                        <dt>
                                            <span class="statistics-dashboard__dot" style="--status-color: {{ $config['color'] }}" aria-hidden="true"></span>
                                            {{ $config['label'] }}
                                        </dt>
                                        <dd>@include('dashboard.number', ['counter' => "module:$code:status:$status", 'value' => $moduleCounts[$status] ?? 0])</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        @include('dashboard.distribution')
    @endif
</section>
