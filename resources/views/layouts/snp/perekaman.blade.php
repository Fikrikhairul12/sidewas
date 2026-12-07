<x-app-layout>
    <div x-data="perekamanSnpModal(@js($clusters), @js($direktorats), @js(collect(old())->only(['editor_record_id', 'butir_id', 'butir_snp'])->all()))" class="space-y-6">
        {{-- Page Header --}}
        <div class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                        SNP Dewas
                    </p>

                    <h1 class="mt-2 text-3xl font-bold text-slate-800">
                        Perekaman SNP Dewas
                    </h1>

                    <p class="mt-2 text-sm text-slate-500">
                        Halaman ini berisi riwayat perekaman Saran Nasihat Pertimbangan Dewan Pengawas.
                    </p>
                </div>

                <div class="flex flex-wrap gap-3">
                    @if (auth()->user()->canCreateSnpPerekaman())
                        <button type="button" @click="openCreateModal = true"
                            class="inline-flex items-center gap-2 rounded-xl px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90"
                            style="background-color: #2377b9;">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            Tambah Perekaman
                        </button>
                    @endif

                </div>
            </div>
        </div>
        @if (session('success'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-700">
                {{ session('success') }}
            </div>
        @endif

        <x-surat-status-summary :statistics="$statistik" :status-options="\App\Services\SnpButirWorkflow::enabled() ? $statusSuratOptions : null" />

        {{-- Filter --}}
        <div x-data="{ openFilter: false }" class="rounded-2xl border border-blue-100 bg-white shadow-sm">
            <button type="button" @click="openFilter = !openFilter"
                class="flex w-full items-center justify-between px-6 py-4 text-left">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50"
                        style="color: #2377b9;">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h18M6 12h12M10 19.5h4" />
                        </svg>
                    </div>

                    <div>
                        <p class="font-semibold text-slate-800">Filter Lanjutan</p>
                        <p class="text-sm text-slate-500">
                            Isi minimal satu filter untuk mencari data perekaman SNP.
                        </p>
                    </div>
                </div>

                <svg class="h-5 w-5 text-slate-500 transition-transform" :class="{ 'rotate-180': openFilter }"
                    fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" />
                </svg>
            </button>

            <div x-show="openFilter" x-transition class="border-t border-blue-50 px-6 py-5" style="display: none;">

                <form method="GET" action="{{ route('snp.perekaman') }}">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {{-- Status --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Status</label>
                            <select name="status"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Status</option>
                                @foreach ($statusSuratOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value || ($value === 'proses' && request('status') === 'dalam_proses'))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Direktorat --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Direktorat Penanggung Jawab
                            </label>
                            <select name="direktorat_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Direktorat</option>
                                @foreach ($direktorats as $direktorat)
                                    <option value="{{ $direktorat->id }}" @selected(request('direktorat_id') == $direktorat->id)>
                                        {{ $direktorat->nama_direktorat }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Unit Kerja Utama --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Unit Kerja Utama
                            </label>
                            <select name="unit_kerja_utama_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Unit Kerja Utama</option>
                                @foreach ($unitKerjas as $unit)
                                    <option value="{{ $unit->id }}" @selected(request('unit_kerja_utama_id') == $unit->id)>
                                        {{ $unit->kode_unit }} - {{ $unit->nama_unit }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- PIC Pendukung --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                PIC Pendukung
                            </label>
                            <select name="unit_kerja_pendukung_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua PIC Pendukung</option>
                                @foreach ($unitKerjas as $unit)
                                    <option value="{{ $unit->id }}" @selected(request('unit_kerja_pendukung_id') == $unit->id)>
                                        {{ $unit->kode_unit }} - {{ $unit->nama_unit }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Komite --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Komite</label>
                            <select name="komite_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Komite</option>
                                @foreach ($komites as $komite)
                                    <option value="{{ $komite->id }}" @selected(request('komite_id') == $komite->id)>
                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Cluster --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Cluster</label>
                            <select name="cluster_id" x-model="selectedClusterId"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Cluster</option>
                                @foreach ($clusters->where('status', 'active') as $cluster)
                                    <option value="{{ $cluster->id }}" @selected(request('cluster_id') == $cluster->id)>
                                        {{ $cluster->nama_cluster }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Sub Cluster --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Sub Cluster</label>
                            <select name="sub_cluster_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Sub Cluster</option>

                                @if (request('sub_cluster_id'))
                                    @foreach ($clusters as $cluster)
                                        @foreach ($cluster->subClusters as $subCluster)
                                            <option value="{{ $subCluster->id }}" @selected(request('sub_cluster_id') == $subCluster->id)>
                                                {{ $subCluster->nama_sub_cluster }}
                                            </option>
                                        @endforeach
                                    @endforeach
                                @else
                                    <template x-for="subCluster in filteredSubClusters" :key="subCluster.id">
                                        <option :value="subCluster.id" x-text="subCluster.nama_sub_cluster"></option>
                                    </template>
                                @endif
                            </select>
                        </div>

                        {{-- Tanggal Mulai --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Tanggal Mulai</label>
                            <input type="date" name="tanggal_mulai" value="{{ request('tanggal_mulai') }}"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>

                        {{-- Tanggal Selesai --}}
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Tanggal Selesai</label>
                            <input type="date" name="tanggal_selesai" value="{{ request('tanggal_selesai') }}"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>

                        {{-- Kata Kunci --}}
                        <div class="md:col-span-2 xl:col-span-3">
                            <label class="mb-2 block text-sm font-medium text-slate-700">Kata Kunci</label>
                            <input type="text" name="keyword" value="{{ request('keyword') }}"
                                placeholder="Cari ID SNP, nomor surat, perihal, ID butir, atau isi butir..."
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                    </div>

                    <div class="mt-5 flex justify-end gap-3">
                        <a href="{{ route('snp.perekaman') }}"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Reset
                        </a>

                        <button type="submit"
                            class="rounded-xl px-4 py-2 text-sm font-semibold text-white hover:opacity-90"
                            style="background-color: #2377b9;">
                            Terapkan Filter
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
            <div
                class="flex flex-col gap-4 border-b border-blue-50 px-6 py-5 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 class="text-lg font-bold text-slate-800">
                        Riwayat Perekaman
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Daftar SNP Dewas yang sudah pernah direkam ke sistem.
                    </p>
                </div>

            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                Informasi Surat
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                Butir SNP
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                Cluster
                            </th>
                            <th class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                Status
                            </th>
                            <th
                                class="px-6 py-4 text-center text-xs font-bold uppercase tracking-wider text-slate-600">
                                Aksi
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($records as $record)
                            @php
                                $isArsip = $record instanceof \App\Models\SnpArsip;
                            @endphp
                            @if ($isArsip)
                                @php
                                    $detailRecordPayload = $archiveDetails[$record->id];
                                    $butirCount = count($detailRecordPayload['butirs']);
                                @endphp
                            @else
                            @php
                                $butirCount = $record->butirSnp->count();
                                $detailRecordPayload = [
                                    'id' => $record->id,
                                    'id_snp' => $record->id_snp,
                                    'nomor_surat' => $record->nomor_surat,
                                    'status' => $record->status,
                                    'status_label' => $record->statusLabel(),
                                    'closed_count' => \App\Services\SnpButirWorkflow::enabled() ? $record->butirSnp->whereNotNull('closed_review_id')->count() : null,
                                    'status_color' => \App\Enums\SuratStatus::colorFor($record->status),
                                    'status_text_color' => \App\Enums\SuratStatus::textColorFor($record->status),
                                    'batas_status_awal' => $record->batasStatusAwal()?->format('d/m/Y'),
                                    'dates' => \App\Services\IsianUnitTahapService::enabled('snp') ? app(\App\Services\SuratTanggalService::class)->presentation($record) : null,
                                    'cluster' => $record->cluster?->nama_cluster,
                                    'sub_cluster' => $record->subCluster?->nama_sub_cluster,
                                    'butirs' => $record->butirSnp
                                        ->map(function ($butir) {
                                            $picUtama = $butir->butirPics
                                                ->where('jenis_pic', 'utama')
                                                ->first();
                                            $picPendukung = $butir->butirPics->where('jenis_pic', 'pendukung');
                                            $komite = $butir->butirPics
                                                ->where('jenis_pic', 'komite')
                                                ->first();

                                            return [
                                                'id' => $butir->id,
                                                'id_butir_snp' => $butir->id_butir_snp,
                                                'butir_snp' => $butir->butir_snp,
                                                'status_label' => \App\Services\SnpButirWorkflow::enabled()
                                                    ? (app(\App\Services\SnpButirWorkflow::class)->closedLabel($butir) ?? 'Dalam proses') : null,
                                                'ringkasan' => \Illuminate\Support\Str::limit(app(\App\Services\SnpButirContent::class)->plain($butir->butir_snp), 90),
                                                'pic_utama' => $picUtama?->unitKerja
                                                    ? $picUtama->unitKerja->kode_unit .
                                                        ' - ' .
                                                        $picUtama->unitKerja->nama_unit
                                                    : '-',
                                                'pic_pendukung' => $picPendukung
                                                    ->map(
                                                        fn($pic) => $pic->unitKerja
                                                            ? $pic->unitKerja->kode_unit .
                                                                ' - ' .
                                                                $pic->unitKerja->nama_unit
                                                            : null,
                                                    )
                                                    ->filter()
                                                    ->values()
                                                    ->all(),
                                                'komite' => $komite?->komite
                                                    ? $komite->komite->kode_komite .
                                                        ' - ' .
                                                        $komite->komite->nama_komite
                                                    : '-',
                                            ];
                                        })
                                        ->values()
                                        ->all(),
                                ];
                                $editRecordPayload = [
                                    'id' => $record->id,
                                    'id_snp' => $record->id_snp,
                                    'nomor_surat' => $record->nomor_surat,
                                    'tanggal_surat' => optional($record->tanggal_surat)->format('Y-m-d'),
                                    'periode_dewas' => $record->periode_dewas ?? '',
                                    'perihal_surat' => $record->perihal_surat,
                                    'cluster_id' => $record->cluster_id,
                                    'sub_cluster_id' => $record->sub_cluster_id,
                                    'status' => $record->status,
                                    'butirs' => $record->butirSnp
                                        ->whereNull('closed_review_id')
                                        ->map(function ($butir) {
                                            $picUtama = $butir->butirPics
                                                ->where('jenis_pic', 'utama')
                                                ->first();
                                            $picPendukung = $butir->butirPics->where('jenis_pic', 'pendukung');
                                            $komite = $butir->butirPics
                                                ->where('jenis_pic', 'komite')
                                                ->first();

                                            return [
                                                'id' => $butir->id,
                                                'id_butir_snp' => $butir->id_butir_snp,
                                                'butir_snp' => $butir->butir_snp,
                                                'status' => $butir->status,
                                                'pic_utama_id' => $picUtama?->unit_kerja_id,
                                                'pic_utama_direktorat_id' => $picUtama?->unitKerja?->direktorat_id,
                                                'pic_pendukung_ids' => $picPendukung
                                                    ->pluck('unit_kerja_id')
                                                    ->filter()
                                                    ->values()
                                                    ->all(),
                                                'komite_id' => $komite?->komite_id,
                                            ];
                                        })
                                        ->values()
                                        ->all(),
                                ];
                            @endphp
                            @endif
                            <tr class="border-b border-slate-200 transition hover:bg-blue-50/40" data-snp-jenis="{{ $isArsip ? 'arsip' : 'aktif' }}">
                                {{-- Informasi Surat --}}
                                <td class="px-6 py-6 align-top">
                                    <div class="space-y-2">
                                        <p class="text-sm font-bold tracking-wide" style="color: #2377b9;">
                                            {{ $detailRecordPayload['id_snp'] }}
                                        </p>

                                        <p class="text-xs text-slate-700">
                                            <span class="font-medium">Nomor:</span>
                                            {{ $record->nomor_surat ?: '-' }}
                                        </p>

                                        <p class="text-xs text-slate-700">
                                            <span class="font-medium">Tanggal Surat:</span>
                                            {{ $record->tanggal_surat ? \Carbon\Carbon::parse($record->tanggal_surat)->format('d/m/Y') : '-' }}
                                        </p>

                                        @if ($record->periode_dewas)
                                            <p class="text-xs text-slate-700">
                                                <span class="font-medium">Periode Dewas:</span>
                                                {{ \App\Models\SnpRecord::PERIODE_DEWAS[$record->periode_dewas] ?? $record->periode_dewas }}
                                            </p>
                                        @endif

                                        <p
                                            class="max-w-md text-xs font-medium uppercase leading-relaxed text-slate-800">
                                            {{ $record->perihal_surat }}
                                        </p>

                                        <div class="mt-3">
                                            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">
                                                Dokumen Surat
                                            </p>

                                            @if ($isArsip ? isset($record->berkas['dokumen-surat']) : $record->dokumen)
                                                <a href="{{ $isArsip ? route('snp.arsip.dokumen', ['arsip' => $record->uuid, 'slot' => 'dokumen-surat']) : route('snp.perekaman.dokumen', $record->id) }}"
                                                    class="mt-2 inline-flex rounded-lg px-3 py-2 text-xs font-bold text-white hover:opacity-90"
                                                    style="background-color: #2377b9;">
                                                    Download Dokumen
                                                </a>
                                            @else
                                                <p class="mt-1 text-xs text-slate-400">
                                                    -
                                                </p>
                                            @endif
                                        </div>

                                        <div class="mt-3">
                                            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">
                                                Dokumen Memo
                                            </p>

                                            @if ($isArsip ? isset($record->berkas['dokumen-memo']) : $record->dokumen_memo)
                                                <a href="{{ $isArsip ? route('snp.arsip.dokumen', ['arsip' => $record->uuid, 'slot' => 'dokumen-memo']) : route('snp.perekaman.dokumen-memo', $record->id) }}"
                                                    class="mt-2 inline-flex rounded-lg px-3 py-2 text-xs font-bold text-white hover:opacity-90"
                                                    style="background-color: #2377b9;">
                                                    Download Memo
                                                </a>
                                            @else
                                                <p class="mt-1 text-xs text-slate-400">
                                                    -
                                                </p>
                                            @endif
                                        </div>

                                        <div class="mt-4 rounded-xl bg-slate-50 p-4">
                                            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">
                                                Jatuh Tempo
                                            </p>

                                            @if ($isArsip)
                                                @if ($detailRecordPayload['dates'])
                                                    <p class="mt-2 text-xs font-semibold text-slate-700">Tanggapan Awal</p>
                                                    @if ($detailRecordPayload['dates']['mulai'])
                                                        <p class="text-xs text-slate-600">Mulai: {{ $detailRecordPayload['dates']['mulai'] }}</p>
                                                    @endif
                                                    <p class="text-xs text-slate-600">Batas: {{ $detailRecordPayload['dates']['batas'] }}</p>
                                                @else
                                                    <p class="mt-1 text-sm font-bold text-slate-800">-</p>
                                                @endif
                                            @elseif (\App\Services\IsianUnitTahapService::enabled('snp'))
                                                <x-surat-tenggat :record="$record" />
                                            @else
                                            <p class="mt-1 text-sm font-bold text-slate-800">
                                                {{ $record->jth_tempo ? \Carbon\Carbon::parse($record->jth_tempo)->format('d/m/Y') : '-' }}
                                            </p>
                                            @endif

                                            <p class="mt-2 text-xs text-slate-500">
                                                Diinput oleh:
                                                {{ $record->creator?->name ?? '-' }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                {{-- Butir SNP --}}
                                <td class="px-6 py-6 align-top">
                                    @if ($butirCount === 1)
                                        @php
                                            $butir = $detailRecordPayload['butirs'][0];
                                        @endphp
                                        <div>
                                            <p class="text-sm font-bold tracking-wide" style="color: #2377b9;">
                                                {{ $butir['id_butir_snp'] }}
                                            </p>
                                            <x-snp-butir-preview class="mt-3" :content="$butir['butir_snp']" :butir-id="$butir['id_butir_snp']" :show-read-button="false" context="Perekaman SNP" />

                                            <div class="mt-5 space-y-4">
                                                <div>
                                                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">PIC Utama</p>
                                                    @if ($butir['pic_utama'] !== '-')
                                                        <span class="mt-2 inline-flex rounded-full px-4 py-1.5 text-xs font-bold text-white" style="background-color: #6bb17e;">
                                                            {{ $butir['pic_utama'] }}
                                                        </span>
                                                    @else
                                                        <p class="mt-1 text-sm text-slate-400">-</p>
                                                    @endif
                                                </div>

                                                <div>
                                                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">PIC Pendukung</p>
                                                    @if ($butir['pic_pendukung'] !== [])
                                                        <div class="mt-2 flex flex-wrap gap-2">
                                                            @foreach ($butir['pic_pendukung'] as $pic)
                                                                <span class="inline-flex rounded-full px-4 py-1.5 text-xs font-bold text-slate-700" style="background-color: #c8e079;">
                                                                    {{ $pic }}
                                                                </span>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <p class="mt-1 text-sm text-slate-400">-</p>
                                                    @endif
                                                </div>

                                                <div>
                                                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Komite Dewas</p>
                                                    @if ($butir['komite'] !== '-')
                                                        <span class="mt-2 inline-flex rounded-full px-4 py-1.5 text-xs font-bold text-white" style="background-color: #2377b9;">
                                                            {{ $butir['komite'] }}
                                                        </span>
                                                    @else
                                                        <p class="mt-1 text-sm text-slate-400">-</p>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @elseif ($butirCount > 1)
                                        <div class="space-y-3">
                                            <div class="rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-3">
                                                <p class="text-sm font-bold text-slate-800">
                                                    {{ $butirCount }} butir SNP
                                                </p>
                                                <p class="mt-1 text-xs text-slate-500">
                                                    Ringkasan ditampilkan di tabel. Detail lengkap ada di tombol Detail.
                                                </p>
                                            </div>

                                            @foreach (array_slice($detailRecordPayload['butirs'], 0, 3) as $butir)
                                                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                                                    <p class="text-sm font-bold" style="color: #2377b9;">
                                                        {{ $butir['id_butir_snp'] }}
                                                    </p>
                                                    <x-snp-butir-preview class="mt-2" :content="$butir['butir_snp']" :butir-id="$butir['id_butir_snp']" :show-read-button="false" context="Perekaman SNP" />
                                                </div>
                                            @endforeach

                                            @if ($butirCount > 3)
                                                <p class="text-xs font-semibold text-slate-500">
                                                    + {{ $butirCount - 3 }} butir lainnya
                                                </p>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-sm text-slate-400">-</span>
                                    @endif
                                </td>

                                {{-- Cluster --}}
                                <td class="px-6 py-6 align-top">
                                    <p class="max-w-xs text-sm font-bold leading-relaxed text-slate-800">
                                        {{ $record->cluster?->nama_cluster ?? '-' }}
                                    </p>

                                    <p class="mt-2 max-w-xs text-sm leading-relaxed text-slate-500">
                                        {{ $record->subCluster?->nama_sub_cluster ?? '-' }}
                                    </p>
                                </td>

                                {{-- Status --}}
                                <td class="px-6 py-6 align-top">
                                    <span
                                        class="inline-flex text-center rounded-full px-4 py-1.5 text-xs font-bold"
                                        style="background-color: {{ $detailRecordPayload['status_color'] }}; color: {{ $detailRecordPayload['status_text_color'] }};">
                                        {{ $detailRecordPayload['status_label'] }}
                                    </span>
                                    @if (! $isArsip && $record->batasStatusAwal())
                                        <p class="mt-2 text-xs text-slate-500">Batas pencatatan butir: {{ $record->batasStatusAwal()->format('d/m/Y') }} (14 hari kalender).</p>
                                    @endif

                                    <p class="mt-3 text-sm text-slate-500">
                                        {{ $butirCount }} butir
                                        @if (isset($detailRecordPayload['closed_count']) && $butirCount > 0)
                                            · {{ $detailRecordPayload['closed_count'] }} ditutup
                                        @endif
                                    </p>
                                </td>

                                {{-- Aksi --}}
                                <td class="px-6 py-6 align-top">
                                    <div class="flex flex-wrap justify-center gap-2">
                                        @if (! $isArsip && auth()->user()->canCreateSnpPerekaman() && ! $record->isWorkflowClosed())
                                            @if ($record->isButirAdditionLocked())
                                                <button type="button" disabled
                                                    class="cursor-not-allowed rounded-lg bg-slate-200 px-4 py-2 text-xs font-bold text-slate-500 shadow-sm"
                                                    title="Butir tidak dapat ditambah karena satu-satunya butir sudah selesai tuntas.">
                                                    Butir Tuntas
                                                </button>
                                            @else
                                                <button type="button"
                                                    @click="openButirModalFor({
                                                        id: {{ $record->id }},
                                                        id_snp: @js($record->id_snp),
                                                        nomor_surat: @js($record->nomor_surat)
                                                    })"
                                                    class="rounded-lg px-4 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:opacity-90"
                                                    style="background-color: #c8e079;">
                                                    + Butir
                                                </button>
                                            @endif
                                        @endif

                                        <button type="button" @click="openDetailModalFor(@js($detailRecordPayload))"
                                            class="rounded-lg px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:opacity-90"
                                            style="background-color: #6bb17e;">
                                            Detail
                                        </button>

                                        @if ($isArsip && auth()->user()->canManageSnpArchive())
                                            <a href="{{ route('snp.arsip.edit', ['arsip' => $record->uuid]) }}"
                                                class="rounded-lg px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:opacity-90"
                                                style="background-color: #2377b9;">
                                                Edit
                                            </a>
                                        @elseif (! $isArsip && ! $record->isWorkflowClosed())
                                            <button type="button" @click="openEditModalFor(@js($editRecordPayload))"
                                                class="rounded-lg px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:opacity-90"
                                                style="background-color: #2377b9;">
                                                Edit
                                            </button>
                                        @endif

                                        @if (! $isArsip && auth()->user()->canRequestDeleteSnpPerekaman() && ! $record->isWorkflowClosed())
                                            <form method="POST"
                                                action="{{ route('snp.perekaman.destroy.request', $record->id) }}"
                                                onsubmit="return confirm('Ajukan penghapusan perekaman ini?')">
                                                @csrf
                                                @method('DELETE')

                                                <button type="submit"
                                                    class="rounded-lg bg-red-500 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-red-600">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr class="py-3 border-b-4 border-slate-200 transition hover:bg-blue-50/40">
                                <td colspan="5" class="px-6 py-14 text-center">
                                    <p class="text-sm font-semibold text-slate-600">
                                        Belum ada data perekaman SNP.
                                    </p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        Klik tombol Tambah Perekaman untuk menambahkan data pertama.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div
                class="flex flex-col gap-3 border-t border-slate-100 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-500">
                    Menampilkan
                    <span class="font-semibold text-slate-700">{{ $records->firstItem() ?? 0 }}</span>
                    -
                    <span class="font-semibold text-slate-700">{{ $records->lastItem() ?? 0 }}</span>
                    dari
                    <span class="font-semibold text-slate-700">{{ $records->total() }}</span>
                    entri
                </p>

                @include('layouts.partials.compact-pagination', ['paginator' => $records])
            </div>
        </div>

        {{-- Modal Edit Perekaman --}}
        <div x-show="openEditModal" x-transition.opacity
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div @click.outside="openEditModal = false" x-transition
                class="w-full max-w-6xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                            Form Edit Perekaman SNP
                        </p>
                        <h2 class="mt-1 text-2xl font-bold text-slate-800">
                            <span x-text="editRecord?.id_snp"></span>
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Admin dan moderator akan masuk alur pengajuan. Super Admin langsung memperbarui data.
                        </p>
                    </div>

                    <button type="button" @click="openEditModal = false"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ×
                    </button>
                </div>

                <form method="POST" enctype="multipart/form-data" :action="`/snp/perekaman/${editRecord?.id}`"
                    class="px-6 py-6">
                    @csrf
                    @method('PATCH')

                    <template x-if="editRecord && selectedEditButir">
                        <div class="grid gap-5 lg:grid-cols-2">
                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Tanggal Surat
                                </label>

                                <input type="date" name="tanggal_surat" x-model="editRecord.tanggal_surat" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Status Surat
                                </label>

                                <input type="text" readonly
                                    :value="(@js($statusSuratOptions + ['tuntas' => 'Tuntas (Alur Lama)', 'dalam_proses' => 'Dalam proses']))[editRecord.status] ?? '-'"
                                    class="w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm">
                                <p class="mt-1 text-xs text-slate-500">Status mengikuti butir, tanggapan, dan hasil reviu.</p>
                            </div>

                            <div class="lg:col-span-2">
                                <label for="periode-dewas-edit" class="mb-2 block text-sm font-semibold text-slate-700">Periode Dewas</label>
                                <select id="periode-dewas-edit" name="periode_dewas" x-model="editRecord.periode_dewas"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Periode Dewas</option>
                                    @foreach (\App\Models\SnpRecord::PERIODE_DEWAS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="lg:col-span-2">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Perihal Surat
                                </label>

                                <textarea name="perihal_surat" x-model="editRecord.perihal_surat" rows="3" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></textarea>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Cluster
                                </label>

                                <select name="cluster_id" x-model="editClusterId" @change="editSubClusterId = ''" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Cluster</option>
                                    <template x-for="cluster in editClusters" :key="cluster.id">
                                            <option :value="String(cluster.id)" x-text="cluster.nama_cluster + (cluster.status === 'active' ? '' : ' (Nonaktif)')"></option>
                                        </template>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Sub-Cluster
                                </label>

                                <select name="sub_cluster_id" x-model="editSubClusterId" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Sub-Cluster</option>
                                    <template x-for="subCluster in filteredEditSubClusters" :key="subCluster.id">
                                        <option :value="String(subCluster.id)" x-text="subCluster.nama_sub_cluster"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Dokumen Surat
                                </label>

                                <input type="file" name="dokumen"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm shadow-sm file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                                <p class="mt-1 text-xs text-slate-500">
                                    Kosongkan jika tidak ingin mengganti dokumen.
                                </p>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Dokumen Memo
                                </label>

                                <input type="file" name="dokumen_memo"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm shadow-sm file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                                <p class="mt-1 text-xs text-slate-500">
                                    Kosongkan jika tidak ingin mengganti memo.
                                </p>
                            </div>

                            <div class="lg:col-span-2">
                                <div class="rounded-2xl border border-blue-100 bg-blue-50/40 p-4">
                                    <div class="grid gap-4 lg:grid-cols-2">
                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Butir SNP
                                            </label>

                                            <select name="butir_id" x-model="selectedEditButirId" @change="syncEditButirPic()"
                                                required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <template x-for="butir in editButirs" :key="butir.id">
                                                    <option :value="String(butir.id)" x-text="butir.id_butir_snp"></option>
                                                </template>
                                            </select>
                                        </div>

                                        @unless (\App\Services\ReviuPutaranService::enabled('snp'))
                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Status Butir
                                            </label>

                                            <select name="butir_status" x-model="selectedEditButir.status" required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="terbit">Terbit</option>
                                                <option value="dalam_proses">Dalam Proses</option>
                                                <option value="diusulkan_tuntas">Diusulkan Tuntas</option>
                                                <option value="selesai_tuntas">Selesai Tuntas</option>
                                            </select>
                                        </div>
                                        @endunless

                                        <div class="lg:col-span-2">
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Isi Butir
                                            </label>

                                            <div @snp-editor-change.stop="selectedEditButir.butir_snp = $event.detail">
                                                <x-snp-butir-editor content-expression="selectedEditButir?.butir_snp"
                                                    record-expression="editRecord?.id" key-expression="'edit-' + editorSession + '-' + selectedEditButir?.id" />
                                            </div>
                                        </div>

                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Direktorat Butir
                                            </label>

                                            <select x-model="editDirektoratUtamaId"
                                                @change="selectedEditButir.pic_utama_id = ''" required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">Pilih Direktorat</option>
                                                @foreach ($direktorats as $direktorat)
                                                    <option value="{{ $direktorat->id }}">
                                                        {{ $direktorat->nama_direktorat }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                PIC Utama
                                            </label>

                                            <select name="unit_kerja_utama_id" x-model="selectedEditButir.pic_utama_id"
                                                required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">Pilih PIC Utama</option>
                                                <template x-for="unit in filteredEditUnitKerjaUtama" :key="unit.id">
                                                    <option :value="String(unit.id)"
                                                        x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></option>
                                                </template>
                                            </select>
                                        </div>

                                        <div class="lg:col-span-2">
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                PIC Pendukung
                                            </label>

                                            <div class="rounded-xl border border-slate-300 bg-white">
                                                <div class="border-b border-slate-200 p-3">
                                                    <input type="text" x-model="editPicPendukungSearch"
                                                        placeholder="Cari kode/nama unit kerja..."
                                                        class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                </div>

                                                <div x-show="selectedEditPicPendukungDetail.length > 0"
                                                    class="border-b border-slate-200 bg-slate-50 p-3">
                                                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">
                                                        PIC Pendukung Terpilih
                                                    </p>

                                                    <div class="flex flex-wrap gap-2">
                                                        <template x-for="unit in selectedEditPicPendukungDetail"
                                                            :key="unit.id">
                                                            <span
                                                                class="inline-flex items-center gap-2 rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-700">
                                                                <span
                                                                    x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>

                                                                <button type="button" @click="removeEditPicPendukung(unit.id)"
                                                                    class="text-blue-500 hover:text-red-500">
                                                                    ×
                                                                </button>
                                                            </span>
                                                        </template>
                                                    </div>
                                                </div>

                                                <div class="max-h-56 overflow-y-auto p-3">
                                                    <template x-for="unit in filteredEditAllUnitKerjaPendukung"
                                                        :key="unit.id">
                                                        <label
                                                            class="mb-2 flex cursor-pointer items-start gap-3 rounded-lg border border-slate-100 px-3 py-2 text-sm hover:bg-blue-50">
                                                            <input type="checkbox" :value="String(unit.id)"
                                                                x-model="selectedEditPicPendukung"
                                                                class="mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                                            <span>
                                                                <span class="font-bold text-slate-700"
                                                                    x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>
                                                                <br>
                                                                <span class="text-xs text-slate-500"
                                                                    x-text="unit.direktorat_nama ?? '-'"></span>
                                                            </span>
                                                        </label>
                                                    </template>
                                                </div>

                                                <template x-for="unitId in selectedEditPicPendukung"
                                                    :key="`edit-pic-pendukung-${unitId}`">
                                                    <input type="hidden" name="unit_kerja_pendukung_id[]"
                                                        :value="unitId">
                                                </template>
                                            </div>
                                        </div>

                                        <div class="lg:col-span-2">
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Komite Dewas
                                            </label>

                                            <select name="komite_id" x-model="selectedEditButir.komite_id" required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">Pilih Komite</option>
                                                @foreach ($komites as $komite)
                                                    <option value="{{ $komite->id }}">
                                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div class="mt-8 flex justify-end gap-3 border-t border-slate-100 pt-5">
                        <button type="button" @click="openEditModal = false"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit"
                            class="rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Detail Butir --}}
        <div x-show="openDetailModal" x-transition.opacity
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div @click.outside="openDetailModal = false" x-transition
                class="w-full max-w-6xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div class="flex items-start gap-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-blue-50"
                            style="color: #2377b9;">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6M9 17h4" />
                            </svg>
                        </div>

                        <div>
                            <h2 class="text-2xl font-bold text-slate-800">
                                Detail Butir SNP
                            </h2>
                            <p class="mt-1 text-sm font-semibold text-slate-500" x-text="detailRecord?.id_snp ?? '-'">
                            </p>
                        </div>
                    </div>

                    <button type="button" @click="openDetailModal = false"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="border-b border-slate-100 px-6 py-3">
                    <p class="mb-1 text-xs font-semibold text-slate-500">Status Surat</p>
                    <span class="inline-flex rounded-full px-4 py-1.5 text-xs font-bold"
                        :style="`background-color: ${detailRecord?.status_color}; color: ${detailRecord?.status_text_color}`"
                        x-text="detailRecord?.status_label ?? '-'"></span>
                    <span class="ml-2 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800"
                        x-show="detailRecord?.arsip_tag" x-text="detailRecord?.arsip_tag"></span>
                    <x-surat-tenggat-detail expression="detailRecord?.dates" />
                    @unless (\App\Services\IsianUnitTahapService::enabled('snp'))
                        <p x-show="detailRecord?.batas_status_awal" class="mt-2 text-xs text-slate-500">
                            Batas pencatatan butir: <span x-text="detailRecord?.batas_status_awal"></span> (14 hari kalender dari tanggal surat).
                        </p>
                    @endunless
                </div>

                <div class="flex max-h-[70vh] flex-col overflow-hidden">
                    <details class="shrink-0 border-b border-slate-100 px-6 py-3">
                        <summary class="cursor-pointer text-sm font-semibold text-sidewas-blue">Pilih atau cari butir lain</summary>
                        <div class="mt-3">
                            <div class="relative">
                                <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400"
                                    fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" />
                                </svg>
                                <input type="text" x-model="detailSearch" placeholder="Cari ID / isi butir..."
                                    class="w-full rounded-xl border-slate-300 pl-10 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div class="mt-3 max-h-48 space-y-3 overflow-y-auto pr-1">
                                <template x-for="butir in filteredDetailButirs" :key="butir.id">
                                    <button type="button" @click="selectDetailButir(butir)"
                                        class="block w-full rounded-xl border px-4 py-3 text-left transition hover:bg-blue-50"
                                        :class="String(selectedDetailButir?.id) === String(butir.id)
                                            ? 'border-blue-300 bg-blue-50'
                                            : 'border-slate-200 bg-white'">
                                        <span class="block text-sm font-bold" style="color: #2377b9;"
                                            x-text="butir.id_butir_snp"></span>
                                        <span class="mt-1 block text-sm leading-relaxed text-slate-600"
                                            x-text="butir.ringkasan"></span>
                                    </button>
                                </template>

                                <div x-show="filteredDetailButirs.length === 0"
                                    class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-400">
                                    Butir tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </details>

                    <div class="min-h-0 flex-1 overflow-y-auto p-6">
                        <template x-if="selectedDetailButir">
                            <div class="space-y-5">
                                <div>
                                    <p class="text-2xl font-bold" style="color: #2377b9;"
                                        x-text="selectedDetailButir.id_butir_snp"></p>
                                    <p class="mt-2 font-semibold text-slate-700" x-show="selectedDetailButir.status_label" x-text="selectedDetailButir.status_label"></p>
                                    <p class="mt-2 text-sm text-slate-500">
                                        Cluster:
                                        <span x-text="detailRecord?.cluster ?? '-'"></span>
                                        <template x-if="detailRecord?.sub_cluster">
                                            <span>
                                                /
                                                <span x-text="detailRecord.sub_cluster"></span>
                                            </span>
                                        </template>
                                    </p>
                                </div>

                                <x-snp-butir-preview content-expression="selectedDetailButir.butir_snp" id-expression="selectedDetailButir.id_butir_snp"
                                    items-expression="detailButirs" :expanded="true" context="Perekaman SNP" />

                                <template x-if="selectedDetailButir.putaran?.length">
                                    <section class="space-y-2">
                                        <p class="text-sm font-bold text-slate-600" x-text="detailRecord?.arsip_tag ? 'Riwayat Butir' : 'Riwayat putaran'"></p>
                                        <template x-for="round in selectedDetailButir.putaran" :key="round.key">
                                            <div class="rounded-xl bg-slate-50 p-3 text-sm text-slate-700">
                                                <p class="font-semibold" x-text="round.label"></p>
                                                <p x-show="round.mulai" x-text="'Mulai ' + round.mulai"></p>
                                                <p x-show="round.batas" x-text="'Batas ' + round.batas"></p>
                                                <p x-show="round.keputusan" x-text="round.keputusan"></p>
                                            </div>
                                        </template>
                                    </section>
                                </template>

                                <div class="space-y-3">
                                    <div
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 md:grid-cols-[150px_minmax(0,1fr)] md:items-center">
                                        <p class="text-sm font-bold text-slate-600">PIC Utama</p>
                                        <span
                                            class="inline-flex w-fit rounded-full px-4 py-1.5 text-xs font-bold text-white"
                                            style="background-color: #6bb17e;"
                                            x-text="selectedDetailButir.pic_utama"></span>
                                    </div>

                                    <div
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 md:grid-cols-[150px_minmax(0,1fr)] md:items-center">
                                        <p class="text-sm font-bold text-slate-600">PIC Pendukung</p>
                                        <div class="flex flex-wrap gap-2"
                                            x-show="selectedDetailButir.pic_pendukung.length > 0">
                                            <template x-for="unit in selectedDetailButir.pic_pendukung"
                                                :key="unit">
                                                <span
                                                    class="inline-flex rounded-full px-4 py-1.5 text-xs font-bold text-slate-700"
                                                    style="background-color: #c8e079;" x-text="unit"></span>
                                            </template>
                                        </div>
                                        <p class="text-sm text-slate-400"
                                            x-show="selectedDetailButir.pic_pendukung.length === 0">
                                            -
                                        </p>
                                    </div>

                                    <div
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 md:grid-cols-[150px_minmax(0,1fr)] md:items-center">
                                        <p class="text-sm font-bold text-slate-600">Komite Dewas</p>
                                        <span
                                            class="inline-flex w-fit rounded-full px-4 py-1.5 text-xs font-bold text-white"
                                            style="background-color: #2377b9;"
                                            x-text="selectedDetailButir.komite"></span>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div x-show="!selectedDetailButir"
                            class="rounded-xl border border-dashed border-slate-200 px-4 py-14 text-center text-sm text-slate-400">
                            Surat ini belum memiliki butir SNP.
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-100 px-6 py-4">
                    <button type="button" @click="openDetailModal = false"
                        class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Tutup
                    </button>

                    <button type="button" @click="openDetailModal = false"
                        class="rounded-xl px-5 py-3 text-sm font-semibold text-white hover:opacity-90"
                        style="background-color: #2377b9;">
                        Pilih Butir Ini
                    </button>
                </div>
            </div>
        </div>

        {{-- Modal Tambah Perekaman --}}
        <div x-show="openCreateModal" x-transition.opacity
            @if ($errors->has('nomor_surat'))
                x-init="openCreateModal = true; selectedClusterId = @js((string) old('cluster_id')); selectedSubClusterId = @js((string) old('sub_cluster_id'))"
            @endif
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div @click.outside="openCreateModal = false" x-transition
                class="w-full max-w-3xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                            Form Perekaman Surat
                        </p>

                        <h2 class="mt-1 text-2xl font-bold text-slate-800">
                            Tambah Perekaman SNP Dewas
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            {{ \App\Services\IsianUnitTahapService::enabled('snp') ? 'ID SNP dan status Draft dibuat otomatis. Batas respons dimulai saat butir tersedia bagi unit.' : 'ID SNP, tanggal jatuh tempo, dan status draft akan dibuat otomatis.' }}
                        </p>
                    </div>

                    <button type="button" @click="openCreateModal = false"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('snp.perekaman.store') }}" enctype="multipart/form-data"
                    class="px-6 py-6">
                    @csrf

                    @php
                        $recordErrors = collect($errors->messages())->except('nomor_surat')->flatten();
                    @endphp
                    @if ($recordErrors->isNotEmpty())
                        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                            <p class="font-semibold">Data belum bisa disimpan.</p>
                            <ul class="mt-2 list-disc pl-5">
                                @foreach ($recordErrors as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="grid gap-5 lg:grid-cols-2">
                        <div x-data="snpLetterNumber(@js(route('snp.perekaman.cek-nomor-surat')), null, @js($errors->first('nomor_surat')))">
                            <label for="snp-create-letter-number" class="mb-2 block text-sm font-semibold text-slate-700">
                                Nomor Surat
                            </label>
                            <input id="snp-create-letter-number" type="text" name="nomor_surat" value="{{ old('nomor_surat') }}" required maxlength="255"
                                x-ref="letterNumber" @input="editNumber($el)" @change="checkNumber($el)"
                                aria-describedby="snp-create-letter-error" :aria-invalid="String(!!numberError)"
                                placeholder="Contoh: B/XXXX/MMYYYY"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <p id="snp-create-letter-error" role="status" x-show="numberError" x-text="numberError"
                                class="mt-1 text-sm text-red-700" style="display: none;">{{ $errors->first('nomor_surat') }}</p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Tanggal Surat
                            </label>
                            <input type="date" name="tanggal_surat" value="{{ old('tanggal_surat') }}" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <p class="mt-1 text-xs text-slate-500">
                                {{ \App\Services\IsianUnitTahapService::enabled('snp') ? 'Tanggal surat tidak menentukan batas respons. Batas Tanggapan Awal adalah 14 hari kalender sejak butir tersedia bagi unit.' : 'Tanggal jatuh tempo otomatis 14 hari kerja setelah tanggal ini, di luar Sabtu dan Minggu.' }}
                            </p>
                        </div>

                        <div class="lg:col-span-2">
                            <label for="periode-dewas-create" class="mb-2 block text-sm font-semibold text-slate-700">Periode Dewas</label>
                            <select id="periode-dewas-create" name="periode_dewas"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Periode Dewas</option>
                                @foreach (\App\Models\SnpRecord::PERIODE_DEWAS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('periode_dewas') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Perihal Surat
                            </label>
                            <textarea name="perihal_surat" rows="3" required placeholder="Masukkan perihal surat..."
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('perihal_surat') }}</textarea>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Dokumen Surat
                            </label>

                            <input type="file" name="dokumen"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format: PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Dokumen Memo
                            </label>

                            <input type="file" name="dokumen_memo"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format: PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Cluster
                            </label>
                            <select name="cluster_id" x-model="selectedClusterId" @change="selectedSubClusterId = ''" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Cluster</option>
                                @foreach ($clusters->where('status', 'active') as $cluster)
                                    <option value="{{ $cluster->id }}">
                                        {{ $cluster->nama_cluster }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Sub-Cluster
                            </label>
                            <select name="sub_cluster_id" x-model="selectedSubClusterId" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Sub-Cluster</option>
                                <template x-for="subCluster in filteredSubClusters" :key="subCluster.id">
                                    <option :value="subCluster.id" x-text="subCluster.nama_sub_cluster"></option>
                                </template>
                            </select>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Status
                            </label>
                            <div
                                class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-600">
                                Draft otomatis
                            </div>
                        </div>
                    </div>

                    <div class="mt-8 flex justify-end gap-3 border-t border-slate-100 pt-5">
                        <button type="button" @click="openCreateModal = false"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit"
                            class="rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Simpan Perekaman Surat
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Tambah Butir --}}
        <div x-show="openButirModal" x-transition.opacity
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div @click.outside="openButirModal = false" x-transition
                class="w-full max-w-4xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                            Tambah Butir SNP
                        </p>
                        <h2 class="mt-1 text-2xl font-bold text-slate-800">
                            Surat <span x-text="selectedRecord?.id_snp"></span>
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            ID Butir SNP akan dibuat otomatis.
                        </p>
                    </div>

                    <button type="button" @click="openButirModal = false"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ✕
                    </button>
                </div>

                <form method="POST" :action="`/snp/perekaman/${selectedRecord?.id}/butir`" class="px-6 py-6">
                    @csrf

                    <div class="grid gap-5 lg:grid-cols-2">
                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Isi Butir SNP
                            </label>
                            <div @snp-editor-change.stop="newButirContent = $event.detail">
                                <x-snp-butir-editor content-expression="newButirContent" record-expression="selectedRecord?.id"
                                    key-expression="'new-' + editorSession + '-' + selectedRecord?.id" />
                            </div>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Direktorat Penanggung Jawab
                            </label>
                            <select x-model="selectedDirektoratUtamaId" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Direktorat</option>
                                @foreach ($direktorats as $direktorat)
                                    <option value="{{ $direktorat->id }}">
                                        {{ $direktorat->nama_direktorat }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                PIC Utama
                            </label>
                            <select name="unit_kerja_utama_id" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih PIC Utama</option>
                                <template x-for="unit in filteredUnitKerjaUtama" :key="unit.id">
                                    <option :value="unit.id"
                                        x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></option>
                                </template>
                            </select>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                PIC Pendukung
                            </label>

                            <div class="rounded-xl border border-slate-300 bg-white">
                                {{-- Search --}}
                                <div class="border-b border-slate-200 p-3">
                                    <input type="text" x-model="picPendukungSearch"
                                        placeholder="Cari kode/nama unit kerja, contoh: SDW, LND, KEU..."
                                        class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                </div>

                                {{-- Selected chips --}}
                                <div x-show="selectedPicPendukungDetail.length > 0"
                                    class="border-b border-slate-200 bg-slate-50 p-3">
                                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">
                                        PIC Pendukung Terpilih
                                    </p>

                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="unit in selectedPicPendukungDetail"
                                            :key="`selected-${unit.id}`">
                                            <span
                                                class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold text-slate-700"
                                                style="background-color: #c8e079;">
                                                <span x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>

                                                <button type="button" @click="removePicPendukung(unit.id)"
                                                    class="font-bold text-slate-600 hover:text-red-600">
                                                    ×
                                                </button>
                                            </span>
                                        </template>
                                    </div>
                                </div>

                                {{-- Checkbox list --}}
                                <div class="max-h-64 overflow-y-auto p-3">
                                    <div class="grid gap-2 md:grid-cols-2">
                                        <template x-for="unit in filteredAllUnitKerjaPendukung" :key="unit.id">
                                            <label
                                                class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-100 p-3 transition hover:bg-blue-50">
                                                <input type="checkbox" :value="String(unit.id)"
                                                    x-model="selectedPicPendukung"
                                                    class="mt-1 rounded border-slate-300 text-blue-600 shadow-sm focus:ring-blue-500">

                                                <span>
                                                    <span class="block text-sm font-semibold text-slate-800"
                                                        x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>

                                                    <span class="mt-1 block text-xs text-slate-500"
                                                        x-text="unit.direktorat_nama"></span>
                                                </span>
                                            </label>
                                        </template>
                                    </div>

                                    <div x-show="filteredAllUnitKerjaPendukung.length === 0"
                                        class="py-8 text-center text-sm text-slate-400">
                                        Unit kerja tidak ditemukan.
                                    </div>
                                </div>
                            </div>

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Ketik kode/nama unit, lalu centang unit kerja yang ingin dijadikan PIC
                                pendukung.
                            </p>
                        </div>

                        <template x-for="picId in selectedPicPendukung" :key="`hidden-pic-${picId}`">
                            <input type="hidden" name="unit_kerja_pendukung_id[]" :value="picId">
                        </template>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Komite Dewas
                            </label>
                            <select name="komite_id" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Komite</option>
                                @foreach ($komites as $komite)
                                    <option value="{{ $komite->id }}">
                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mt-8 flex justify-end gap-3 border-t border-slate-100 pt-5">
                        <button type="button" @click="openButirModal = false"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit"
                            class="rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Simpan Butir
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
