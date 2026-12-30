<x-app-layout>
    <div x-data="{ openModal: false, selectedItem: {} }" class="snp-workflow snp-workflow--letters snp-kompilasi"
        @keydown.escape.window="if (!$event.target.closest?.('dialog[open]')) openModal = false">
        <x-snp-workflow-header title="Kompilasi Tanggapan dan Tindak Lanjut SNP"
            description="Rangkum isian unit kerja dan kirim kompilasi ke reviu Dewas. Kompilasi dapat dikirim sebelum seluruh unit mengisi."
            :show-eyebrow="false" />

        @if (session('success'))
            <div role="status" data-snp-workflow-success class="snp-workflow-notice snp-workflow-notice--success">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error') || $errors->any())
            <div role="alert" data-snp-workflow-errors class="snp-workflow-notice snp-workflow-notice--error">
                @if (session('error'))<p>{{ session('error') }}</p>@endif
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <x-snp-surat-list :paginator="$kompilasiItems" :action="route('snp.kompilasi.index')" :enhanced="true"
            :filter-fields="['tahap_kompilasi', 'status', 'cluster_id', 'direktorat_id', 'unit_kerja_utama_id', 'komite_id']">
            <x-slot:filters>
                <form method="GET" action="{{ route('snp.kompilasi.index') }}">
                    <input type="hidden" name="per_page" value="{{ $kompilasiItems->perPage() }}">
                    @if (request()->filled('keyword'))
                        <input type="hidden" name="keyword" value="{{ request('keyword') }}">
                    @endif
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <div>
                            <label for="filter-tahap-kompilasi" class="mb-2 block text-sm font-medium text-slate-700">Tahap Kompilasi</label>
                            <select id="filter-tahap-kompilasi" name="tahap_kompilasi"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Tahap</option>
                                <option value="tanggapan" @selected(request('tahap_kompilasi') === 'tanggapan')>Tanggapan</option>
                                <option value="tindak_lanjut" @selected(request('tahap_kompilasi') === 'tindak_lanjut')>Tindak Lanjut</option>
                            </select>
                        </div>

                        <div>
                            <label for="filter-snp-status" class="mb-2 block text-sm font-medium text-slate-700">Status Kompilasi</label>
                            <select id="filter-snp-status" name="status"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Status</option>
                                @foreach ($statusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="filter-snp-cluster" class="mb-2 block text-sm font-medium text-slate-700">Cluster</label>
                            <select id="filter-snp-cluster" name="cluster_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Cluster</option>
                                @foreach ($clusters as $cluster)
                                    <option value="{{ $cluster->id }}" @selected(request('cluster_id') == $cluster->id)>
                                        {{ $cluster->nama_cluster }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="filter-snp-direktorat" class="mb-2 block text-sm font-medium text-slate-700">Direktorat</label>
                            <select id="filter-snp-direktorat" name="direktorat_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Direktorat</option>
                                @foreach ($direktorats as $direktorat)
                                    <option value="{{ $direktorat->id }}" @selected(request('direktorat_id') == $direktorat->id)>
                                        {{ $direktorat->nama_direktorat }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="filter-snp-unit-utama" class="mb-2 block text-sm font-medium text-slate-700">Unit Kerja Utama</label>
                            <select id="filter-snp-unit-utama" name="unit_kerja_utama_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Unit Kerja Utama</option>
                                @foreach ($unitKerjas as $unit)
                                    <option value="{{ $unit->id }}" @selected(request('unit_kerja_utama_id') == $unit->id)>
                                        {{ $unit->kode_unit }} - {{ $unit->nama_unit }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="filter-snp-komite" class="mb-2 block text-sm font-medium text-slate-700">Komite</label>
                            <select id="filter-snp-komite" name="komite_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Komite</option>
                                @foreach ($komites as $komite)
                                    <option value="{{ $komite->id }}" @selected(request('komite_id') == $komite->id)>
                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                    </div>

                    <div class="mt-5 flex justify-end gap-3">
                        <button type="submit" class="snp-workflow-button snp-workflow-button--primary">
                            Terapkan Filter
                        </button>
                    </div>
                </form>
            </x-slot:filters>
            @foreach ($kompilasiItems as $group)
            <x-snp-surat-card :group="$group" :open="request()->filled('keyword')" :workflow="true">
            <x-slot:progress>
                <x-snp-surat-progress :total="$group['items']->count()" :complete="$group['items']->where('status', 'dalam_proses_reviu_dewas')->count()"
                    label="Progres tahap kompilasi yang ditampilkan" completed-label="tahap dikompilasi"
                    remaining-label="belum dikirim" pending-label="Belum Dikompilasi" complete-label="Terkirim ke Reviu" />
            </x-slot:progress>
            <div class="overflow-x-auto">
                <table class="snp-workflow-table" role="table" aria-label="Butir kompilasi {{ $group['record']?->nomor_surat }}">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col">
                                Butir SNP
                            </th>
                            <th scope="col">
                                Isian Unit
                            </th>
                            <th scope="col">
                                Hasil Kompilasi
                            </th>
                            <th scope="col">
                                Aksi
                            </th>
                        </tr>
                    </thead>

                    <tbody class="bg-white">
                        @foreach ($group['items'] as $item)
                            @php
                                $butir = $item->butir;
                                $record = $butir?->record;
                                $kompilasi = $item->kompilasi;
                                $locked = $item->status === 'dalam_proses_reviu_dewas';
                                $statusLabel = $locked ? 'Dalam Proses Reviu Dewas' : 'Belum Dikompilasi';
                                $canOpenCompilation = $canCreateKompilasi && ! $locked;
                                $visibleDataUnit = $item->data_unit->take(2);
                                $remainingDataUnitCount = max($item->data_unit->count() - $visibleDataUnit->count(), 0);
                                $remainingDataUnitLabel =
                                    $item->tahap === 'tanggapan' ? 'tanggapan lainnya' : 'tindak lanjut lainnya';
                            @endphp

                            <tr class="hover:bg-blue-50/40"
                                data-snp-butir-search="{{ $butir->id_butir_snp.' '.app(\App\Services\SnpButirContent::class)->plain($butir->butir_snp) }}"
                                x-show="matchesButir($el)">
                                <td class="px-6 py-6 align-top">
                                    <p class="snp-workflow-item-id">
                                        {{ $butir->id_butir_snp }}
                                    </p>
                                    <span class="snp-workflow-badge snp-workflow-mobile-status" data-status="{{ $item->status }}">{{ $statusLabel }}</span>
                                    <x-snp-butir-preview class="mt-2" :content="$butir->butir_snp" :butir-id="$butir->id_butir_snp" context="Kompilasi SNP" />

                                    <div class="mt-2">
                                        <span class="snp-workflow-badge" data-status="info">
                                            {{ $item->tahap_label }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-6 py-6 align-top">
                                    <span class="snp-workflow-mobile-label" aria-hidden="true">Isian Unit</span>
                                    @forelse ($visibleDataUnit as $picId => $rows)
                                        @php
                                            $firstRow = $rows->first();
                                            $unit = $firstRow?->butirPic?->unitKerja;
                                            $unitLabel = trim(
                                                ($unit?->kode_unit ?? '-') . ' - ' . ($unit?->nama_unit ?? '-'),
                                            );
                                        @endphp

                                        <div class="snp-workflow-unit">
                                            <div class="flex flex-wrap items-start justify-between gap-3">
                                                <p class="font-semibold text-slate-700">
                                                    {{ $unitLabel }}
                                                </p>

                                                <span
                                                    class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-500">
                                                    {{ $rows->count() }} data
                                                </span>
                                            </div>

                                            @php
                                                $previewRow = $rows->first();
                                                $previewText =
                                                    $item->tahap === 'tanggapan'
                                                        ? $previewRow?->tanggapan
                                                        : $previewRow?->tindak_lanjut;
                                            @endphp

                                            <div class="mt-2">
                                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">
                                                    {{ $item->tahap === 'tanggapan' ? 'Tanggapan Singkat' : 'Tindak Lanjut Singkat' }}
                                                </p>
                                                <x-snp-workflow-preview label="isian unit">
                                                    <x-rich-content :content="$previewText" />
                                                    <p class="mt-2 whitespace-pre-line">Deliverables: {{ $previewRow?->deliverables ?? '-' }}</p>
                                                </x-snp-workflow-preview>

                                                @if ($item->tahap === 'tanggapan' && $previewRow?->ubah_tgl)
                                                    <p class="mt-3 text-xs text-slate-500">
                                                        Pengajuan ubah tanggal:
                                                        <span class="font-bold text-slate-700">
                                                            {{ \Carbon\Carbon::parse($previewRow->ubah_tgl)->format('d/m/Y') }}
                                                        </span>
                                                    </p>
                                                @endif

                                                @if ($item->tahap === 'tindak_lanjut')
                                                    <p class="mt-3 text-xs text-slate-500">
                                                        Jatuh Tempo:
                                                        <span class="font-bold text-slate-700">
                                                            {{ $previewRow?->jth_tempo ? \Carbon\Carbon::parse($previewRow->jth_tempo)->format('d/m/Y') : '-' }}
                                                        </span>
                                                    </p>
                                                @endif

                                                <p class="mt-3 text-xs text-slate-500">
                                                    Diinput oleh:
                                                    <span class="font-bold text-slate-700">
                                                        {{ $previewRow?->creator?->name ?? '-' }}
                                                    </span>
                                                </p>
                                            </div>

                                            @if ($rows->count() > 1)
                                                <p class="mt-3 text-xs font-semibold text-slate-500">
                                                    + {{ $rows->count() - 1 }} data lainnya dari unit ini.
                                                </p>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="text-xs text-slate-400">Belum ada data PIC Unit.</p>
                                    @endforelse

                                    @if ($remainingDataUnitCount > 0)
                                        <p class="text-xs font-bold text-slate-500">
                                            + {{ $remainingDataUnitCount }} {{ $remainingDataUnitLabel }}
                                        </p>
                                    @endif
                                </td>

                                <td class="px-6 py-6 align-top">
                                    <span class="snp-workflow-mobile-label" aria-hidden="true">Hasil Kompilasi</span>
                                    <span class="snp-workflow-badge snp-workflow-desktop-status" data-status="{{ $item->status }}">
                                        {{ $statusLabel }}
                                    </span>

                                    @if ($item->tahap === 'tanggapan')
                                        @include('layouts.snp.partials.letter-details', ['details' => [
                                            'Nomor Surat Dari Direksi' => $kompilasi?->nomor_surat_direksi,
                                            'Tanggal Surat' => $kompilasi?->tanggal_surat?->format('d/m/Y'),
                                            'Perihal Surat' => $kompilasi?->perihal_surat,
                                        ]])
                                    @endif
                                    @if ($kompilasi?->hasil_kompilasi || $kompilasi?->deliverables)
                                        <x-snp-workflow-preview :expandable="!$canOpenCompilation" label="hasil kompilasi">
                                            @if ($kompilasi->hasil_kompilasi)
                                                <x-rich-content :content="$kompilasi->hasil_kompilasi" />
                                            @endif
                                            @if ($kompilasi->deliverables)
                                                <p class="mt-2 whitespace-pre-line">Deliverables Kompilasi: {{ $kompilasi->deliverables }}</p>
                                            @endif
                                        </x-snp-workflow-preview>
                                    @else
                                        <p class="mt-2 text-slate-500">Belum ada hasil kompilasi.</p>
                                    @endif

                                    @if ($kompilasi?->ubah_tgl)
                                        <p class="mt-4 text-xs font-bold uppercase tracking-wide text-slate-500">
                                            Pengajuan Ubah Tanggal
                                        </p>

                                        <p class="mt-2 text-xs text-slate-800">
                                            {{ \Carbon\Carbon::parse($kompilasi->ubah_tgl)->format('d/m/Y') }}
                                        </p>

                                        <p class="mt-1 text-xs text-slate-500">
                                            Status:
                                            <span class="font-bold text-slate-700">
                                                {{ ucwords(str_replace('_', ' ', $kompilasi->status_pengajuan_tgl ?? '-')) }}
                                            </span>
                                        </p>
                                    @endif

                                    @if ($kompilasi?->dokumen)
                                        <div class="mt-4">
                                            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">
                                                Dokumen Kompilasi
                                            </p>
                                            <a href="{{ route('snp.kompilasi.dokumen', $kompilasi->id) }}"
                                                class="snp-workflow-link mt-2 inline-block">
                                                Download Dokumen
                                            </a>
                                        </div>
                                    @endif
                                </td>

                                <td class="px-6 py-6 align-top">
                                    <div class="snp-workflow-actions">
                                        @if ($locked && $kompilasi?->canEditLetter(auth()->user()))
                                            @include('layouts.snp.partials.edit-compilation-letter-button', ['compilation' => $kompilasi])
                                        @elseif ($locked)
                                            <button type="button" disabled
                                                class="snp-workflow-button snp-kompilasi__action">
                                                Sudah Masuk Reviu
                                            </button>
                                        @elseif (! $canCreateKompilasi)
                                            <span class="snp-kompilasi__read-only">
                                                Hanya dapat melihat
                                            </span>
                                        @else
                                            <button type="button" data-snp-legacy-action
                                                @click="selectedItem = {
                                                    id: {{ $butir->id }},
                                                    id_butir_snp: @js($butir->id_butir_snp),
                                                    butir_snp: @js($butir->butir_snp),
                                                    tahap: @js($item->tahap),
                                                    putaran_tl: @js($item->putaran_tl ?? 1),
                                                    tahap_label: @js($item->tahap_label),
                                                    hasil_kompilasi: @js($kompilasi?->hasil_kompilasi ?? ''),
                                                    record_id: {{ $butir->record?->id ?? 'null' }},
                                                    image_upload_url: @js(route('snp.kompilasi.images.store', ['butir' => $butir->id, 'tahap_kompilasi' => $item->tahap, 'putaran_tl' => $item->putaran_tl ?? 1], false)),
                                                    deliverables: @js($kompilasi?->deliverables ?? ''),
                                                    nomor_surat_direksi: @js($kompilasi?->nomor_surat_direksi ?? ''),
                                                    tanggal_surat: @js($kompilasi?->tanggal_surat?->toDateString() ?? ''),
                                                    perihal_surat: @js($kompilasi?->perihal_surat ?? ''),
                                                    ubah_tgl: @js($kompilasi?->ubah_tgl ? \Carbon\Carbon::parse($kompilasi->ubah_tgl)->format('Y-m-d') : ''),
                                                }; openModal = true"
                                                class="snp-workflow-button snp-workflow-button--primary snp-kompilasi__action">
                                                Kompilasi
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            </x-snp-surat-card>
            @endforeach
        </x-snp-surat-list>

        @if ($canCreateKompilasi)
            <div x-show="openModal" x-transition.opacity.duration.180ms data-snp-workflow-modal x-snp-workflow-modal="openModal"
                class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
                style="display: none;">
                <div @click.outside="openModal = false" class="snp-workflow-dialog snp-kompilasi__dialog"
                    x-data="{ submitting: false }" @pageshow.window="submitting = false"
                    @submit="if (!$event.defaultPrevented) { submitting = true; $dispatch('snp-surat-submitting') }"
                    role="dialog" aria-modal="true" aria-labelledby="judul-dialog-kompilasi">

                <header class="snp-workflow-dialog__header">
                    <div>
                        <p class="text-sm font-semibold">
                            <span x-text="selectedItem?.tahap_label"></span>
                        </p>

                        <h2 id="judul-dialog-kompilasi" class="mt-1">
                            <span x-text="selectedItem?.id_butir_snp"></span>
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            Setelah disimpan, data masuk ke proses reviu Dewas dan tidak bisa dikompilasi ulang.
                        </p>
                    </div>

                    <button type="button" @click="openModal = false" data-snp-modal-close aria-label="Tutup modal"
                        class="snp-workflow-button">
                        @include('layouts.sidebar-icon', ['icon' => 'close'])
                    </button>
                </header>

                <div class="snp-workflow-dialog__body">
                <form method="POST" :action="`/snp/kompilasi/${selectedItem?.id}`" enctype="multipart/form-data"
                    id="snp-workflow-kompilasi-form" :aria-busy="submitting">
                    @csrf
                    <x-snp-butir-preview class="mb-5" content-expression="selectedItem?.butir_snp" id-expression="selectedItem?.id_butir_snp" context="Rujukan kompilasi SNP" />

                    <input type="hidden" name="tahap_kompilasi" :value="selectedItem?.tahap">

                    <input type="hidden" name="putaran_tl" :value="selectedItem?.putaran_tl ?? 1">

                    <template x-if="selectedItem?.tahap === 'tanggapan'">
                        <div class="mb-5">
                            @include('layouts.snp.partials.letter-fields', [
                                'state' => 'selectedItem',
                                'numberField' => 'nomor_surat_direksi', 'numberLabel' => 'Nomor Surat Dari Direksi',
                                'dateField' => 'tanggal_surat', 'dateLabel' => 'Tanggal Surat',
                            ])
                        </div>
                    </template>

                    <div class="grid gap-5">
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Hasil Kompilasi
                            </label>

                            <x-snp-butir-editor name="hasil_kompilasi" label="Hasil Kompilasi"
                                content-expression="selectedItem?.hasil_kompilasi"
                                record-expression="selectedItem?.record_id"
                                key-expression="openModal ? selectedItem?.image_upload_url : 'closed'"
                                upload-url-expression="selectedItem?.image_upload_url" />
                            <p class="mt-2 text-xs text-slate-500">Cantumkan nomor surat kompilasi, tanggal, dan isi kompilasi.</p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Deliverables Kompilasi
                            </label>

                            <textarea name="deliverables" rows="3" x-model="selectedItem.deliverables"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                placeholder="Opsional. Masukkan deliverables hasil kompilasi..."></textarea>
                        </div>

                        <template x-if="selectedItem?.tahap === 'tanggapan'">
                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Pengajuan Ubah Tanggal Jatuh Tempo
                                </label>

                                <input type="date" name="ubah_tgl" x-model="selectedItem.ubah_tgl"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                                <p class="mt-1 text-xs text-slate-500">
                                    Opsional. Diisi jika hasil kompilasi tanggapan mengajukan perubahan jatuh tempo.
                                </p>
                            </div>
                        </template>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Dokumen Kompilasi (Dokumen Surat & Deliverables)
                            </label>

                            <input type="file" name="dokumen"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>
                    </div>

                </form>
                </div>
                <x-snp-workflow-form-actions form="snp-workflow-kompilasi-form" submit="Simpan dan Kirim ke Reviu Dewas"
                    submit-expression="submitting ? 'Mengirim…' : 'Simpan dan Kirim ke Reviu Dewas'" busy-expression="submitting" />
                </div>
            </div>
        @endif
        @if (auth()->user()->isSuperAdmin())
            @include('layouts.snp.partials.edit-compilation-letter-modal')
        @endif
    </div>
</x-app-layout>
