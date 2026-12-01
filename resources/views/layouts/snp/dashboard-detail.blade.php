<x-app-layout>
    @php
        $params = $query + array_filter(['periode_dewas' => $period]);
        $detailUrl = fn (array $parameters = []): string => route('snp.dashboard.detail', array_filter($parameters + $params, fn ($value): bool => $value !== null && $value !== ''));
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $isProcess = $mode === 'proses';
        $isStatus = $mode === 'status';
        $canReview = auth()->user()->canAccessSnpReview();
        $labels = \App\Services\SnpDashboard::LABELS;
        $tabs = [
            ['mode' => 'kompilasi', 'committee' => null, 'label' => 'Kompilasi SNP Dewas', 'count' => $letterCount],
            ['mode' => 'status', 'committee' => null, 'label' => 'Status Surat & Butir', 'count' => $letterCount],
        ];
        if (($isProcess && $committee === null) || $progressByCommittee->isEmpty()) {
            $tabs[] = ['mode' => 'proses', 'committee' => null, 'label' => 'Semua Butir Proses', 'count' => $progressCount];
        }
        foreach ($committeeLabels as $id => $label) {
            $tabs[] = ['mode' => 'proses', 'committee' => $id, 'label' => 'Proses '.$label, 'count' => $progressByCommittee->get($id, 0)];
        }
        $columns = $isProcess
            ? ['' => 'No.', 'nomor' => 'Surat SNP', 'perihal' => 'Perihal', 'butir' => 'Butir SNP', 'unit' => 'Unit Kerja PIC', 'deliverables' => 'Deliverables', 'tempo' => 'Jatuh Tempo', 'state' => 'Status Butir', 'history' => 'Riwayat']
            : ['' => 'No.', 'tahun' => 'Tahun', 'nomor' => 'No. Surat', 'perihal' => 'Perihal', 'area' => 'Area Pengawasan', 'komite' => 'Komite Dewas',
                ...($isStatus ? ['proses' => 'Proses', 'selesai' => 'Selesai', 'tidak_dapat' => 'Tidak dapat ditindaklanjuti', 'total' => 'Total', 'status' => 'Status Surat'] : [])];
        $sortable = ['tahun', 'nomor', 'perihal', 'area', 'selesai', 'status', 'butir'];
        $yearChoices = ['' => 'Semua'] + $years->mapWithKeys(fn (string $label): array => [$label => $label])->all();
    @endphp

    <header class="snp-card snp-detail-heading" data-snp-reveal>
        <div>
            <a class="snp-record-link" href="{{ route('snp.dashboard', array_filter(['periode_dewas' => $period])) }}">‹ Ringkasan dashboard</a>
            <h1>Detil Tindak Lanjut SNP Dewan Pengawas</h1>
        </div>
    </header>

    <nav class="snp-detail-tabs" aria-label="Tampilan Detil TL SNP">
        @foreach ($tabs as $tab)
            @php
                $active = $mode === $tab['mode'] && (! $isProcess || $committee === $tab['committee']);
            @endphp
            <a href="{{ $detailUrl(['tampilan' => $tab['mode'], 'komite_id' => $tab['committee'], 'urut' => null, 'arah' => null]) }}"
                @if ($active) aria-current="page" @endif>
                {{ $tab['label'] }} <span>{{ $number($tab['count']) }}</span>
            </a>
        @endforeach
    </nav>

    <section class="snp-card snp-detail-data" aria-label="Daftar SNP" data-snp-reveal>
        <form class="snp-detail-filters" method="GET" action="{{ route('snp.dashboard.detail') }}">
            @foreach (array_intersect_key($query, array_flip(['tampilan', 'tahun', 'komite_id', 'area_id', 'direktorat_id', 'unit_id', 'urut', 'arah'])) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <label for="snp-detail-keyword" class="sr-only">Cari</label>
            <input id="snp-detail-keyword" name="keyword" type="search" value="{{ $keyword }}" placeholder="Cari nomor surat, perihal, butir, atau unit">
            <label for="snp-detail-period">Periode Dewas</label>
            <select id="snp-detail-period" name="periode_dewas">
                <option value="">Semua periode</option>
                @foreach ($periods as $value => $label)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit">Terapkan</button>
        </form>

        <div class="snp-detail-choices" aria-label="Tahun terbit">
            <span>Tahun terbit</span>
            @foreach ($yearChoices as $value => $label)
                <a href="{{ $detailUrl(['tahun' => $value]) }}"
                    @if ($year === (string) $value) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>

        @if (! $isProcess && $committeeLabels !== [])
            <div class="snp-detail-choices" aria-label="Komite Dewas">
                <span>Komite</span>
                <a href="{{ $detailUrl(['komite_id' => null]) }}" @if ($committee === null) aria-current="true" @endif>Semua</a>
                @foreach ($committeeLabels as $id => $label)
                    <a href="{{ $detailUrl(['komite_id' => $id]) }}" @if ($committee === $id) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
        @endif
        @if ($scopeLabels !== [])
            <p class="snp-detail-scope"><strong>{{ implode(' · ', $scopeLabels) }}</strong>
                <a class="snp-record-link" href="{{ $detailUrl(['area_id' => null, 'direktorat_id' => null, 'unit_id' => null]) }}">Hapus filter</a>
            </p>
        @endif

        @if ($rows->isEmpty())
            <p class="snp-empty">Tidak ada data SNP untuk filter ini.</p>
        @else
            <div class="snp-table-panel snp-detail-table">
                <div class="snp-table-scroll" tabindex="0" role="region" aria-label="Hasil pencarian SNP">
                    <table>
                        <thead>
                            <tr>
                                @foreach ($columns as $key => $label)
                                    <th scope="col" @if ($sort === $key && $key !== '') aria-sort="{{ $direction === 'naik' ? 'ascending' : 'descending' }}" @endif>
                                        @if (in_array($key, $sortable, true))
                                            <a href="{{ $detailUrl(['urut' => $key, 'arah' => $sort === $key && $direction === 'naik' ? 'turun' : 'naik']) }}">
                                                {{ $label }} <span aria-hidden="true">{{ $sort === $key && $direction === 'naik' ? '▴' : '▾' }}</span>
                                            </a>
                                        @else
                                            {{ $label }}
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    ['entry' => $entry, 'item' => $item] = $row;
                                    $record = $entry['record'];
                                    $recordUrl = route('snp.perekaman', ['keyword' => $record->id_snp]);
                                    $rowCounts = $entry['counts'];
                                @endphp
                                <tr>
                                    <td>{{ $rows->firstItem() + $loop->index }}</td>
                                    @if (! $isProcess)
                                        <td>{{ $entry['year'] }}</td>
                                    @endif
                                    <td><a class="snp-record-link" href="{{ $recordUrl }}">{{ $record->nomor_surat }}</a></td>
                                    <td class="snp-detail-subject">{{ $record->perihal_surat ?: '-' }}</td>
                                    @if ($isProcess)
                                        @php
                                            $stage = $record->getRelations()['tahapAktif'] ?? null;
                                            $deadline = $stage ? $stage->jatuh_tempo : $record->jth_tempo;
                                        @endphp
                                        <td class="snp-detail-subject">
                                            {{ Str::limit(trim(strip_tags($item['butir']->butir_snp ?? '')), 170) ?: '-' }}
                                            <a class="snp-record-link snp-butir-link" href="{{ $recordUrl }}">Lihat butir</a>
                                        </td>
                                        <td>{{ $units->only($item['unit_ids'])->pluck('nama_unit')->implode(', ') ?: '-' }}</td>
                                        <td>{{ Str::limit(trim(strip_tags($item['deliverables'] ?? '')), 100) ?: '-' }}</td>
                                        <td class="snp-detail-date">{{ $deadline?->locale('id')->translatedFormat('j M Y') ?? '-' }}</td>
                                        <td><span class="snp-detail-state" style="--state-color: var(--snp-{{ $item['state'] }})">{{ $labels[$item['state']] }}</span></td>
                                        <td>
                                            @if ($canReview)
                                                <a class="snp-record-link" href="{{ route('snp.reviu.index', ['keyword' => $item['butir']->id_butir_snp]) }}">Reviu</a>
                                            @else
                                                <a class="snp-record-link" href="{{ $recordUrl }}">Surat</a>
                                            @endif
                                        </td>
                                    @else
                                        <td>
                                            {{ $record->cluster?->nama_cluster ?? '-' }}
                                            @if ($record->subCluster)
                                                <small class="snp-detail-note">{{ $record->subCluster->nama_sub_cluster }}</small>
                                            @endif
                                        </td>
                                        <td>{{ implode(', ', \Illuminate\Support\Arr::only($committeeLabels, $entry['committee_ids'])) ?: '-' }}</td>
                                        @if ($isStatus)
                                            <td>{{ $number($rowCounts['reviu'] + $rowCounts['kompilasi'] + $rowCounts['direksi']) }}</td>
                                            <td>{{ $number($rowCounts['selesai']) }}</td>
                                            <td>{{ $number($rowCounts['tidak_dapat']) }}</td>
                                            <td>{{ $number($entry['items']->count()) }}</td>
                                            <td><span class="snp-detail-state">{{ \App\Enums\SuratStatus::labelFor($record->status) }}</span></td>
                                        @endif
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="snp-detail-pagination">{{ $rows->links() }}</div>
        @endif
    </section>
</x-app-layout>
