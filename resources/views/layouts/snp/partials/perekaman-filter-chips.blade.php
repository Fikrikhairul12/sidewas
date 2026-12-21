@php
    $labels = [
        'keyword' => 'Pencarian',
        'status' => 'Status surat',
        'keterlambatan' => 'Tindak lanjut',
        'direktorat_id' => 'Direktorat',
        'unit_kerja_utama_id' => 'Unit kerja utama',
        'unit_kerja_pendukung_id' => 'PIC pendukung',
        'komite_id' => 'Komite Dewas',
        'cluster_id' => 'Cluster',
        'sub_cluster_id' => 'Subcluster',
        'tanggal_mulai' => 'Dari tanggal',
        'tanggal_selesai' => 'Sampai tanggal',
    ];
    $activeFilters = collect(request()->only(array_keys($labels)))
        ->filter(fn ($value) => is_scalar($value) && filled($value));
@endphp

@if ($activeFilters->isNotEmpty())
    <ul class="snp-perekaman-filter-chips" aria-label="Filter aktif">
        @foreach ($activeFilters as $field => $value)
            @php
                $display = match ($field) {
                    'status' => $statusSuratOptions[$value === 'dalam_proses' ? 'proses' : $value] ?? $value,
                    'keterlambatan' => ['terlambat' => 'Terlambat', 'tidak_terlambat' => 'Tanpa penanda terlambat'][$value] ?? $value,
                    'direktorat_id' => $direktorats->find($value)?->nama_direktorat ?? $value,
                    'unit_kerja_utama_id', 'unit_kerja_pendukung_id' => $unitKerjas->find($value)?->nama_unit ?? $value,
                    'komite_id' => $komites->find($value)?->nama_komite ?? $value,
                    'cluster_id' => $clusters->find($value)?->nama_cluster ?? $value,
                    'sub_cluster_id' => $clusters->flatMap->subClusters->firstWhere('id', $value)?->nama_sub_cluster ?? $value,
                    default => $value,
                };
                $removeUrl = route('snp.perekaman', [
                    ...\Illuminate\Support\Arr::except(request()->query(), [$field, $records->getPageName()]),
                    'per_page' => $records->perPage(),
                ]);
            @endphp
            <li>
                <a href="{{ $removeUrl }}" data-snp-surat-filter-remove="{{ $field }}"
                    aria-label="Hapus filter {{ $labels[$field] }} {{ $display }}">
                    <span><strong>{{ $labels[$field] }}</strong> · {{ $display }}</span>
                    @include('layouts.sidebar-icon', ['icon' => 'close', 'iconClass' => 'h-3.5 w-3.5 shrink-0'])
                </a>
            </li>
        @endforeach
    </ul>
@endif
