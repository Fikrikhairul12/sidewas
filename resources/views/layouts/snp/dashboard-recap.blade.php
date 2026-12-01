<section class="snp-card snp-recap" aria-labelledby="snp-recap-{{ $key }}" x-data="{ table: false }">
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
        <div x-show="!table">
            @if ($key === 'komite')
                <div class="snp-committees">
                    @foreach ($rows as $entry)
                        @php
                            $row = $entry['counts'];
                            $total = $items($row);
                            $offset = 0;
                            $segments = [];
                            foreach ($states as $status => $label) {
                                $end = $offset + $row[$status] / max(1, $total);
                                $segments[] = "var(--snp-{$status}) {$offset}turn {$end}turn";
                                $offset = $end;
                            }
                        @endphp
                        <article class="snp-committee" data-committee="{{ $entry['label'] }}">
                            <div class="snp-committee-heading">
                                <h3>{{ $entry['label'] }}</h3>
                                <span>{{ $number($row['surat']) }} surat</span>
                            </div>
                            <div class="snp-donut" style="--donut: {{ $total ? 'conic-gradient('.implode(', ', $segments).')' : 'var(--line-soft)' }}">
                                <div><strong>{{ (int) round($row['selesai'] / max(1, $total) * 100) }}%</strong><span>selesai</span></div>
                            </div>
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
            @else
                <div class="snp-year-chart">
                    <canvas id="snp-year-chart" role="img" aria-label="Jumlah butir dan status tindak lanjut SNP per tahun. Rincian angka tersedia melalui tombol Tabel."></canvas>
                </div>
                <ul class="snp-chart-legend">
                    <li><i class="snp-legend-total"></i>Jumlah butir SNP</li>
                    @foreach ($states as $status => $label)
                        @if ($counts[$status] > 0)
                            <li><i style="--segment: var(--snp-{{ $status }})"></i>{{ $label }}</li>
                        @endif
                    @endforeach
                </ul>
                <script type="application/json" id="snp-year-chart-data">{!! \Illuminate\Support\Js::encode([
                    'rows' => $rows,
                    'states' => array_filter($states, fn (string $status): bool => $counts[$status] > 0, ARRAY_FILTER_USE_KEY),
                ]) !!}</script>
            @endif
        </div>

        <div class="snp-table-panel" x-show="table" style="display: none">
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
