<section class="snp-card snp-recap snp-anchor" id="{{ $key }}" aria-labelledby="snp-recap-{{ $key }}"
    x-data="{ table: false, hasSwitchedView: false }" x-init="$watch('table', () => hasSwitchedView = true)"
    :class="{ 'snp-view-switched': hasSwitchedView }">
    <div class="snp-recap-heading">
        <div class="snp-recap-title">
            <span class="snp-heading-icon">
                @include('layouts.sidebar-icon', ['icon' => $icon, 'iconClass' => 'h-5 w-5'])
            </span>
            <div>
                <h2 id="snp-recap-{{ $key }}">{{ $title }}</h2>
                <p class="snp-muted">{{ $description }}</p>
            </div>
        </div>
        @if ($rows !== [])
            <div class="snp-view-switch" role="group" aria-label="Tampilan rekap {{ $key }}">
                <button type="button" @click="table = false" :aria-pressed="(!table).toString()" aria-pressed="true">Grafik</button>
                <button type="button" @click="table = true" :aria-pressed="table.toString()" aria-pressed="false">Tabel</button>
            </div>
        @endif
    </div>

    @if ($rows === [])
        <p class="snp-empty">Belum ada data untuk rekap {{ $key }} pada periode ini.</p>
    @else
        @if ($key === 'komite')
                <div class="snp-committees" data-snp-reveal>
                    @foreach ($rows as $entry)
                        @php
                            $row = $entry['counts'];
                            $total = $items($row);
                        @endphp
                        <article class="snp-committee" data-committee="{{ $entry['label'] }}">
                            <div class="snp-committee-heading">
                                <h3>{{ $entry['label'] }}</h3>
                                <span>{{ $number($row['surat']) }} surat</span>
                            </div>
                            @include('layouts.snp.dashboard-donut', ['row' => $row])
                            <dl class="snp-committee-counts">
                                @foreach ($states as $status => $label)
                                    <div>
                                        <dt><i style="--segment: var(--snp-{{ $status }})"></i>{{ $label }}</dt>
                                        <dd>{{ $number($row[$status]) }}</dd>
                                    </div>
                                @endforeach
                                <div class="snp-committee-total">
                                    <dt>Total butir</dt>
                                    <dd>{{ $number($total) }}</dd>
                                </div>
                            </dl>
                        </article>
                    @endforeach
                </div>
        @endif

        @php
            $chart = $key === 'komite' ? 'committee' : 'year';
            $chartStates = [
                'selesai' => $states['selesai'],
                'proses' => 'Proses',
                ...($counts['tidak_dapat'] > 0 ? ['tidak_dapat' => $states['tidak_dapat']] : []),
            ];
            $chartRows = array_map(fn (array $entry): array => [
                'label' => $entry['label'],
                'counts' => $entry['counts'] + ['proses' => $process($entry['counts']), 'jumlah' => $items($entry['counts'])],
            ], $rows);
        @endphp
        <div x-show="!table" class="snp-chart-panel snp-view-panel">
            <div class="snp-year-chart" data-snp-reveal>
                <canvas id="snp-{{ $chart }}-chart" role="img" aria-label="Jumlah butir dan status tindak lanjut SNP per {{ $key }}. Rincian angka tersedia melalui tombol Tabel."></canvas>
            </div>
            <ul class="snp-chart-legend">
                <li><i @class(['snp-legend-total' => $key === 'tahun', 'snp-legend-volume' => $key === 'komite'])></i>Jumlah butir SNP</li>
                @foreach ($chartStates as $status => $label)
                    <li><i style="--segment: var(--snp-{{ $status }})"></i>{{ $label }}</li>
                @endforeach
            </ul>
            <script type="application/json" id="snp-{{ $chart }}-chart-data">{!! \Illuminate\Support\Js::encode([
                'rows' => $chartRows, 'states' => $chartStates,
            ]) !!}</script>
        </div>

        <div class="snp-table-panel snp-view-panel" x-show="table" style="display: none">
            <div class="snp-table-scroll" tabindex="0" role="region" aria-label="{{ $title }}">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ $group }}</th>
                            <th scope="col">Surat SNP</th>
                            <th scope="col">Butir SNP</th>
                            <th scope="col">Selesai</th>
                            <th scope="col">Proses</th>
                            @foreach ($processKeys as $label)
                                <th scope="col">{{ $label }}</th>
                            @endforeach
                            <th scope="col">Tidak dapat ditindaklanjuti</th>
                            <th scope="col">Komposisi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $entry)
                            @php($row = $entry['counts'])
                            <tr>
                                <th scope="row">{{ $entry['label'] }}</th>
                                <td>{{ $number($row['surat']) }}</td>
                                <td>{{ $number($items($row)) }}</td>
                                <td>{{ $number($row['selesai']) }}</td>
                                <td>{{ $number($process($row)) }}</td>
                                @foreach ($processKeys as $status => $label)
                                    <td>{{ $number($row[$status]) }}</td>
                                @endforeach
                                <td>{{ $number($row['tidak_dapat']) }}</td>
                                <td>@include('layouts.snp.dashboard-stack')</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total unik</th>
                            <td>{{ $number($counts['surat']) }}</td>
                            <td>{{ $number($items($counts)) }}</td>
                            <td>{{ $number($counts['selesai']) }}</td>
                            <td>{{ $number($process($counts)) }}</td>
                            @foreach ($processKeys as $status => $label)
                                <td>{{ $number($counts[$status]) }}</td>
                            @endforeach
                            <td>{{ $number($counts['tidak_dapat']) }}</td>
                            <td>@include('layouts.snp.dashboard-stack', ['row' => $counts])</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @if ($key === 'komite')
                <p class="snp-muted snp-table-note">Satu surat dapat tercatat di beberapa komite. Total menghitung setiap surat dan butir satu kali.</p>
            @endif
        </div>
    @endif
</section>
