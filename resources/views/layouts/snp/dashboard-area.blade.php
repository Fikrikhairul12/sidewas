@php
    $areaModes = ['status' => 'Status', 'komite' => 'Per Komite', 'periode' => 'Per Periode'];
    $palette = ['#326caa', '#4a9c87', '#ae7618', '#7964a9', '#427f94'];
    $areaPeriods = collect($areas)->flatMap(fn (array $row): array => array_keys($row['by_period']))->unique()->all();
    $areaLegends = [
        'status' => ['selesai' => 'Selesai', 'proses' => 'Proses', 'tidak_dapat' => 'Tidak dapat ditindaklanjuti'],
        'komite' => $committeeLabels,
        'periode' => array_intersect_key($periods + ['belum' => 'Belum ditetapkan'], array_flip($areaPeriods)),
    ];
@endphp

<section class="snp-card snp-recap snp-anchor" id="area" aria-labelledby="snp-recap-area"
    x-data="{ view: 'status', table: false, hasSwitchedView: false }"
    x-init="$watch('view', () => hasSwitchedView = true); $watch('table', () => hasSwitchedView = true)"
    :class="{ 'snp-view-switched': hasSwitchedView }">
    <div class="snp-recap-heading">
        <div class="snp-recap-title">
            <span class="snp-heading-icon">@include('layouts.sidebar-icon', ['icon' => 'cluster', 'iconClass' => 'h-5 w-5'])</span>
            <div>
                <h2 id="snp-recap-area">Rekap SNP per Area Pengawasan</h2>
                <p class="snp-muted">Buka area untuk melihat surat yang terkait.</p>
            </div>
        </div>
        @if ($areas !== [])
            <div class="snp-chart-controls">
                <div class="snp-view-switch" role="group" aria-label="Dasar rekap area">
                    @foreach ($areaModes as $mode => $label)
                        <button type="button" @click="view = '{{ $mode }}'" aria-pressed="{{ $mode === 'status' ? 'true' : 'false' }}"
                            :aria-pressed="(view === '{{ $mode }}').toString()">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="snp-view-switch" role="group" aria-label="Tampilan rekap area">
                    <button type="button" @click="table = false" aria-pressed="true" :aria-pressed="(!table).toString()">Grafik</button>
                    <button type="button" @click="table = true" aria-pressed="false" :aria-pressed="table.toString()">Tabel</button>
                </div>
            </div>
        @endif
    </div>

    @if ($areas === [])
        <p class="snp-empty">Belum ada surat untuk rekap area pada periode ini.</p>
    @else
        @foreach ($areaModes as $mode => $modeLabel)
            @php
                $isStatus = $mode === 'status';
                $unitLabel = $isStatus ? 'butir' : 'surat';
                $labels = $areaLegends[$mode];
                $colors = [];
                foreach (array_keys($labels) as $index => $status) {
                    $colors[$status] = $isStatus ? "var(--snp-{$status})" : $palette[$index % count($palette)];
                }
                $areaRows = collect($areas)->map(function (array $row) use ($mode, $isStatus, $items, $process): array {
                    $counts = $row['counts'];

                    return $row + [
                        'total' => $isStatus ? $items($counts) : $counts['surat'],
                        'parts' => match ($mode) {
                            'status' => ['selesai' => $counts['selesai'], 'proses' => $process($counts), 'tidak_dapat' => $counts['tidak_dapat']],
                            'komite' => $row['by_committee'],
                            'periode' => $row['by_period'],
                        },
                    ];
                })->sortBy([['total', 'desc'], ['label', 'asc']])->values();
                $maxArea = max(1, $areaRows->max('total'));
            @endphp

            <div x-show="view === '{{ $mode }}'" @if (! $isStatus) style="display: none" @endif>
                <ul class="snp-chart-legend snp-area-legend snp-view-panel">
                    @foreach ($labels as $status => $label)
                        <li><i style="--segment: {{ $colors[$status] }}"></i>{{ $label }}</li>
                    @endforeach
                </ul>
                <ol class="snp-rank-list" x-show="!table">
                    @foreach ($areaRows as $row)
                        @php($url = route('snp.dashboard.detail', array_filter(['periode_dewas' => $period]) + ['area_id' => $row['id']]))
                        <li class="snp-ranked" style="--row-delay: {{ min($loop->index, 9) * 35 }}ms">
                            <a href="{{ $url }}" class="snp-rank-row" data-snp-letters="area-{{ $row['id'] }}" data-group-label="{{ $row['label'] }}">
                                <span class="snp-rank-number">{{ $loop->iteration }}</span>
                                <span class="snp-rank-main">
                                    <strong>{{ $row['label'] }}</strong>
                                    @include('layouts.snp.dashboard-rank-bar', ['width' => 100 * $row['total'] / $maxArea, 'parts' => $row['parts']])
                                </span>
                                <span class="snp-rank-count"><strong>{{ $number($row['total']) }}</strong><small>{{ $unitLabel }}</small></span>
                                @if ($isStatus)
                                    <span class="snp-rank-rate">{{ (int) round($row['counts']['selesai'] / max(1, $row['total']) * 100) }}% selesai</span>
                                @endif
                                <span class="snp-rank-arrow" aria-hidden="true">›</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
                <div class="snp-table-panel snp-view-panel" x-show="table" style="display: none">
                    <div class="snp-table-scroll" tabindex="0" role="region" aria-label="Tabel area {{ $modeLabel }}">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Area Pengawasan</th>
                                    @foreach ($labels as $label)
                                        <th scope="col">{{ $label }}</th>
                                    @endforeach
                                    <th scope="col">Jumlah {{ $unitLabel }}</th>
                                    <th scope="col">Komposisi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($areaRows as $row)
                                    <tr>
                                        <th scope="row">
                                            <a class="snp-record-link" href="{{ route('snp.dashboard.detail', array_filter(['periode_dewas' => $period]) + ['area_id' => $row['id']]) }}"
                                                data-snp-letters="area-{{ $row['id'] }}" data-group-label="{{ $row['label'] }}">{{ $row['label'] }}</a>
                                        </th>
                                        @foreach ($labels as $status => $label)
                                            <td>{{ $number($row['parts'][$status] ?? 0) }}</td>
                                        @endforeach
                                        <td>{{ $number($row['total']) }}</td>
                                        <td>@include('layouts.snp.dashboard-rank-bar', ['width' => 100, 'parts' => $row['parts']])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($mode === 'komite')
                    <p class="snp-muted snp-table-note">Jumlah surat dihitung satu kali per area. Satu surat dapat tercatat di beberapa komite.</p>
                @endif
            </div>
        @endforeach
    @endif
</section>
