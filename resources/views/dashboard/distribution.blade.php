<section class="statistics-dashboard__surface statistics-dashboard__distribution" aria-labelledby="distribusi-{{ $workflow }}" data-statistics-distribution data-statistics-reveal>
    <header class="statistics-dashboard__chart-heading" data-statistics-trigger>
        <div>
            <h3 id="distribusi-{{ $workflow }}">Distribusi Status {{ ucfirst($unit) }}</h3>
            <p>Jumlah {{ $unit }} menurut status di tiap modul.</p>
        </div>
        @if ($section['total'] > 0)
            <div class="statistics-dashboard__chart-toggle" role="group" aria-label="Tampilan distribusi status {{ $unit }}" data-statistics-toggle hidden>
                <button type="button" aria-controls="grafik-{{ $workflow }}" aria-pressed="false" data-statistics-view="chart">Grafik</button>
                <button type="button" aria-controls="tabel-{{ $workflow }}" aria-pressed="true" data-statistics-view="table">Tabel</button>
            </div>
        @endif
    </header>

    @if ($section['total'] === 0)
        <p class="statistics-dashboard__empty">Belum ada {{ $unit }} yang cocok dengan filter.</p>
    @else
        @php
            $chartRows = $section['modules']->values()->map(fn (array $module): array => [
                'label' => $module['label'],
                'total' => $module[$section['total_field']],
                'counts' => $module[$section['status_field']],
            ]);
        @endphp
        <div id="grafik-{{ $workflow }}" data-statistics-chart hidden>
            <div class="statistics-dashboard__chart-canvas" style="--statistics-chart-rows: {{ $chartRows->count() }}">
                <canvas role="img" aria-label="Grafik jumlah {{ $unit }} per modul. Rincian tersedia pada tampilan Tabel."></canvas>
            </div>
            <ul class="statistics-dashboard__legend" aria-label="Legenda status">
                @foreach ($distribution as $config)
                    <li><span class="statistics-dashboard__dot" style="--status-color: {{ $config['color'] }}" aria-hidden="true"></span>{{ $config['label'] }}</li>
                @endforeach
            </ul>
            <script type="application/json" data-statistics-chart-data>{!! \Illuminate\Support\Js::encode([
                'unit' => $unit,
                'rows' => $chartRows,
                'statuses' => $distribution,
            ]) !!}</script>
        </div>

        <div id="tabel-{{ $workflow }}" data-statistics-table>
            <table aria-label="Jumlah {{ $unit }} menurut status dan modul" class="statistics-dashboard__counts">
                <thead>
                    <tr>
                        <th scope="col">Status</th>
                        @foreach ($section['modules'] as $module)
                            <th scope="col">{{ $module['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($distribution as $status => $config)
                        <tr>
                            <th scope="row">
                                <span>
                                    <i class="statistics-dashboard__dot" style="--status-color: {{ $config['color'] }}" aria-hidden="true"></i>
                                    {{ $config['label'] }}
                                </span>
                            </th>
                            @foreach ($section['modules'] as $module)
                                <td>{{ $number($module[$section['status_field']][$status] ?? 0) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">Total {{ $unit }}</th>
                        @foreach ($section['modules'] as $module)
                            <td>{{ $number($module[$section['total_field']]) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>
