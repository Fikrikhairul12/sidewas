<x-app-layout>
    <div x-data="{
        openModal: false,
        openDetailModal: false,
        selectedReview: {},
        detailRecord: null,
        selectedDetailButirId: null,
        detailSearch: '',

        openDetailModalFor(record, selectedButirId) {
            this.detailRecord = record;
            this.selectedDetailButirId = selectedButirId;
            this.detailSearch = '';
            this.openDetailModal = true;
        },

        selectDetailButir(butir) {
            this.selectedDetailButirId = butir.id;
        },

        get detailButirs() {
            return this.detailRecord?.butirs ?? [];
        },

        get filteredDetailButirs() {
            const keyword = this.detailSearch.toLowerCase().trim();

            if (!keyword) {
                return this.detailButirs;
            }

            return this.detailButirs.filter((butir) => {
                return String(butir.id_butir_snp || '').toLowerCase().includes(keyword) ||
                    String(butir.butir_snp || '').toLowerCase().includes(keyword);
            });
        },

        get selectedDetailButir() {
            const selected = this.detailButirs.find((butir) => {
                return String(butir.id) === String(this.selectedDetailButirId);
            });

            if (selected) {
                return selected;
            }

            return this.filteredDetailButirs[0] ?? null;
        },
    }" class="snp-workflow"
        @keydown.escape.window="if (!$event.target.closest?.('dialog[open]')) { openModal = false; openDetailModal = false }">
        <x-snp-workflow-header title="Reviu Tanggapan dan Tindak Lanjut SNP"
            description="Periksa bahan kompilasi dan catat keputusan reviu untuk setiap butir pada putarannya." />

        @if (session('success'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-700">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">
                {{ session('error') }}
            </div>
        @endif

        @error('nomor_surat_direksi')
            <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</p>
        @enderror

        <x-snp-surat-list :paginator="$reviews" :action="route('snp.reviu.index')">
            <x-slot:filters>
                @include('layouts.snp.partials.filter-lanjutan', [
                    'action' => route('snp.reviu.index'), 'statusOptions' => $statusOptions,
                    'pageSize' => $reviews->perPage(), 'embedded' => true, 'externalSearch' => true, 'showReviewStage' => true,
                ])
            </x-slot:filters>
            @foreach ($reviews as $group)
            <x-snp-surat-card :group="$group" :open="$reviews->count() === 1" :workflow="true">
            <div class="overflow-x-auto">
                <table class="snp-workflow-table divide-y divide-slate-200" role="table" aria-label="Butir reviu {{ $group['record']?->nomor_surat }}">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col">
                                Butir SNP
                            </th>
                            <th scope="col">
                                Tahap Reviu
                            </th>
                            <th scope="col">
                                Reviu
                            </th>
                            <th scope="col">
                                Aksi
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-200 bg-white">
                        @foreach ($group['items'] as $review)
                            @php
                                $record = $review->butir?->record;

                                $isTanggapan = $review->tahap_review === 'tanggapan';
                                $nomorDariKompilasi = $review->nomorSuratDireksiDariKompilasi();
                                $nomorSuratDireksi = $nomorDariKompilasi ?? $review->nomor_surat_direksi;
                                $isTindakLanjut = $review->tahap_review === 'tindak_lanjut';

                                $kompilasi = $isTanggapan
                                    ? $review->kompilasiTanggapan
                                    : $review->kompilasiTindakLanjut;

                                $isiKompilasi = $kompilasi?->hasil_kompilasi;
                                $deliverablesKompilasi = $kompilasi?->deliverables;
                                $dokumenAda = $kompilasi?->dokumen;
                                $reviewLabel = ucwords(str_replace('_', ' ', $review->status));

                                $detailRecordPayload = [
                                    'id_snp' => $record?->id_snp,
                                    'nomor_surat' => $record?->nomor_surat,
                                    'perihal_surat' => $record?->perihal_surat,
                                    'butirs' =>
                                        $record?->butirSnp
                                            ?->map(function ($recordButir) {
                                                $reviewTindakLanjut = $recordButir->reviews
                                                    ->where('tahap_review', 'tindak_lanjut')
                                                    ->sortByDesc('putaran_tl')
                                                    ->sortByDesc('id')
                                                    ->first();

                                                $reviewTanggapan = $recordButir->reviews
                                                    ->where('tahap_review', 'tanggapan')
                                                    ->sortByDesc('id')
                                                    ->first();

                                                $reviewAktif = $reviewTindakLanjut ?? $reviewTanggapan;
                                                $tahapAktif = $reviewTindakLanjut ? 'tindak_lanjut' : 'tanggapan';

                                                $kompilasiAktif =
                                                    $tahapAktif === 'tindak_lanjut'
                                                        ? $recordButir->kompilasis
                                                            ->where('tahap_kompilasi', 'tindak_lanjut')
                                                            ->sortByDesc('putaran_tl')
                                                            ->sortByDesc('id')
                                                            ->first()
                                                        : $recordButir->kompilasis
                                                            ->where('tahap_kompilasi', 'tanggapan')
                                                            ->sortByDesc('id')
                                                            ->first();

                                                return [
                                                    'id' => $recordButir->id,
                                                    'id_butir_snp' => $recordButir->id_butir_snp,
                                                    'butir_snp' => $recordButir->butir_snp,
                                                    'butir_singkat' => \Illuminate\Support\Str::limit(app(\App\Services\SnpButirContent::class)->plain($recordButir->butir_snp), 95),
                                                    'tahap' => $tahapAktif,
                                                    'tahap_label' =>
                                                        $tahapAktif === 'tindak_lanjut'
                                                            ? 'Reviu Tindak Lanjut'
                                                            : 'Reviu Tanggapan',
                                                    'kompilasi_label' =>
                                                        $tahapAktif === 'tindak_lanjut'
                                                            ? 'Kompilasi Tindak Lanjut'
                                                            : 'Kompilasi Tanggapan',
                                                    'putaran_tl' => $reviewAktif?->putaran_tl ?? $kompilasiAktif?->putaran_tl,
                                                    'kompilasi' => $kompilasiAktif?->hasil_kompilasi,
                                                    'kompilasi_deliverables' => $kompilasiAktif?->deliverables,
                                                    'status_pengajuan_tgl' => $kompilasiAktif?->status_pengajuan_tgl,
                                                    'ubah_tgl' => $kompilasiAktif?->ubah_tgl
                                                        ? \Carbon\Carbon::parse($kompilasiAktif->ubah_tgl)->format('d/m/Y')
                                                        : null,
                                                    'review_id' => $reviewAktif?->id,
                                                    'status' => $reviewAktif?->status ?? 'belum_ditanggapi',
                                                    'status_label' => ucwords(
                                                        str_replace('_', ' ', $reviewAktif?->status ?? 'belum_ditanggapi'),
                                                    ),
                                                    'hasil_review' => $reviewAktif?->hasil_review,
                                                    'nomor_surat_direksi' => $reviewAktif?->nomor_surat_direksi,
                                                    'nomor_surat_reviu' => $reviewAktif?->nomor_surat_reviu,
                                                    'tanggal_surat_reviu' => $reviewAktif?->tanggal_surat_reviu?->format('d/m/Y'),
                                                    'perihal_surat_reviu' => $reviewAktif?->perihal_surat,
                                                    'review_deliverables' => $reviewAktif?->deliverables,
                                                    'komite' => $reviewAktif?->komite?->kode_komite ?? '-',
                                                    'selesai' => $reviewAktif?->status === 'selesai_tuntas',
                                                ];
                                            })
                                            ->values()
                                            ->all() ?? [],
                                ];
                                $detailButir = collect($detailRecordPayload['butirs'])->firstWhere('id', $review->butir?->id);
                                $hasCompilationDetail = ($detailButir['kompilasi'] ?? null) === $isiKompilasi
                                    && ($detailButir['kompilasi_deliverables'] ?? null) === $deliverablesKompilasi;
                                $hasReviewDetail = ($detailButir['review_id'] ?? null) === $review->id;
                            @endphp

                            <tr class="hover:bg-blue-50/40"
                                data-snp-butir-search="{{ $review->id_butir_snp.' '.app(\App\Services\SnpButirContent::class)->plain($review->butir->butir_snp) }}"
                                x-show="matchesButir($el)">
                                <td class="px-6 py-6 align-top">
                                    <p class="snp-workflow-item-id">
                                        {{ $review->id_butir_snp }}
                                    </p>
                                    <span class="snp-workflow-badge snp-workflow-mobile-status" data-status="{{ $review->status }}">{{ $reviewLabel }}</span>

                                    <x-snp-butir-preview class="mt-3" :content="$review->butir?->butir_snp ?? ''" :butir-id="$review->id_butir_snp" context="Reviu SNP" />

                                    <p class="mt-3 text-xs text-slate-500">
                                        Komite: {{ $review->komite?->kode_komite ?? '-' }}
                                    </p>
                                </td>

                                <td class="px-6 py-6 align-top">
                                    <span class="snp-workflow-mobile-label" aria-hidden="true">Tahap Reviu</span>
                                    <span class="snp-workflow-badge" data-status="info">
                                        {{ $isTanggapan ? 'Reviu Tanggapan' : 'Reviu Tindak Lanjut' }}
                                    </span>

                                    @if ($isTanggapan)
                                        <p class="mt-4 text-xs font-bold uppercase tracking-wide text-slate-500">
                                            Tanggapan
                                        </p>
                                        <x-snp-workflow-preview :expandable="!$hasCompilationDetail" label="bahan reviu">
                                            <x-rich-content :content="$isiKompilasi" />
                                            <p class="mt-2 whitespace-pre-line">Deliverables Tanggapan: {{ $deliverablesKompilasi ?? '-' }}</p>
                                        </x-snp-workflow-preview>

                                        @if ($kompilasi?->ubah_tgl)
                                            <p class="mt-4 text-xs text-slate-500">
                                                Status Pengajuan Tanggal:
                                                <span class="font-bold">
                                                    {{ ucwords(str_replace('_', ' ', $kompilasi?->status_pengajuan_tgl ?? '-')) }}
                                                </span>
                                            </p>

                                            <p class="mt-2 text-xs text-slate-500">
                                                Tanggal Jatuh Tempo Diajukan:
                                                <span class="font-bold text-slate-700">
                                                    {{ \Carbon\Carbon::parse($kompilasi->ubah_tgl)->format('d/m/Y') }}
                                                </span>
                                            </p>
                                        @else
                                            <p class="mt-4 text-xs text-slate-500">
                                                Pengajuan Ubah Tanggal:
                                                <span class="font-bold text-slate-700">Tidak Ada</span>
                                            </p>
                                        @endif
                                    @else
                                        <p class="mt-4 text-xs font-bold uppercase tracking-wide text-slate-500">
                                            Tindak Lanjut
                                        </p>
                                        <x-snp-workflow-preview :expandable="!$hasCompilationDetail" label="bahan reviu">
                                            <x-rich-content :content="$isiKompilasi" />
                                            <p class="mt-2 whitespace-pre-line">Deliverables Tindak Lanjut: {{ $deliverablesKompilasi ?? '-' }}</p>
                                        </x-snp-workflow-preview>

                                        <p class="mt-4 text-xs text-slate-500">
                                            Jatuh Tempo:
                                            <span class="font-bold">
                                                {{ $record?->jth_tempo ? \Carbon\Carbon::parse($record->jth_tempo)->format('d/m/Y') : '-' }}
                                            </span>
                                        </p>
                                    @endif

                                    <p class="mt-4 text-xs font-bold uppercase tracking-wide text-slate-500">
                                        Dokumen
                                    </p>

                                    @if ($dokumenAda || $review->dokumen_memo)
                                        <div class="mt-2 flex flex-wrap gap-2">
                                            @if ($dokumenAda)
                                                <a href="{{ route('snp.reviu.dokumen', $review->id) }}"
                                                    class="snp-workflow-link">
                                                    Download Dokumen
                                                </a>
                                            @endif

                                            @if ($review->dokumen_memo)
                                                <a href="{{ route('snp.reviu.dokumen-memo', $review->id) }}"
                                                    class="snp-workflow-link">
                                                    Memo Reviu (Komite Kepada Ketua Dewas)
                                                </a>
                                            @endif
                                        </div>
                                    @else
                                        <p class="mt-2 text-xs text-slate-400">-</p>
                                    @endif
                                </td>

                                <td class="px-6 py-6 align-top">
                                    <span class="snp-workflow-mobile-label" aria-hidden="true">Hasil Reviu</span>
                                    <span class="snp-workflow-badge snp-workflow-desktop-status" data-status="{{ $review->status }}">{{ $reviewLabel }}</span>
                                    @if (filled($nomorSuratDireksi))
                                        <p class="mt-2 text-xs text-slate-600">{{ $isTanggapan ? 'Nomor Surat dari Direksi yang Akan Direviu' : 'Nomor Surat dari Direksi' }} {{ $nomorSuratDireksi }}</p>
                                    @endif
                                    @if ($isTanggapan)
                                        @include('layouts.snp.partials.letter-details', ['details' => [
                                            'Nomor Surat Reviu' => $review->nomor_surat_reviu,
                                            'Tanggal Surat Reviu' => $review->tanggal_surat_reviu?->format('d/m/Y'),
                                            'Perihal Surat' => $review->perihal_surat,
                                        ]])
                                    @endif

                                    <x-snp-workflow-preview :expandable="!$hasReviewDetail" label="hasil reviu">
                                        <x-rich-content :content="$review->hasil_review" />
                                        <p class="mt-2 whitespace-pre-line">Deliverables Reviu: {{ $review->deliverables ?? '-' }}</p>
                                    </x-snp-workflow-preview>
                                </td>

                                <td class="px-6 py-6 align-top">
                                    <div class="snp-workflow-actions">
                                        <button type="button" data-snp-legacy-detail
                                            @click="openDetailModalFor(@js($detailRecordPayload), {{ $review->butir?->id ?? 'null' }})"
                                            class="snp-workflow-button">
                                            Detail
                                        </button>

                                        @if (
                                            ($review->tahap_review === 'tanggapan' && $review->status === 'dalam_proses_tindak_lanjut_direksi') ||
                                                ($review->tahap_review === 'tindak_lanjut' && $review->status === 'dalam_proses_tindak_lanjut_direksi') ||
                                                ($review->tahap_review === 'tindak_lanjut' && $review->status === 'selesai_tuntas'))
                                            <button type="button" disabled
                                                class="snp-workflow-button">
                                                Sudah Direviu
                                            </button>
                                        @elseif (auth()->user()->canReviewSnpByKomite($review->komite_id))
                                            <button type="button" data-snp-legacy-action
                                                @click="selectedReview = {
                                                    id: {{ $review->id }},
                                                    id_butir_snp: @js($review->id_butir_snp),
                                                    butir_snp: @js($review->butir?->butir_snp),
                                                    tahap_review: @js($review->tahap_review),
                                                    status: @js($review->status),
                                                    nomor_surat_direksi: @js($nomorSuratDireksi ?? ''),
                                                    nomor_surat_direksi_dari_kompilasi: @js($nomorDariKompilasi !== null),
                                                    nomor_surat_reviu: @js($review->nomor_surat_reviu ?? ''),
                                                    tanggal_surat_reviu: @js($review->tanggal_surat_reviu?->toDateString() ?? ''),
                                                    perihal_surat: @js($review->perihal_surat ?? ''),
                                                    status_pengajuan_tgl: @js($kompilasi?->status_pengajuan_tgl ?? 'pending'),
                                                    hasil_review: @js($review->hasil_review ?? ''),
                                                    record_id: {{ $review->butir?->record?->id ?? 'null' }},
                                                    image_upload_url: @js(route('snp.reviu.images.store', $review->id, false)),
                                                    deliverables: @js($review->deliverables ?? '')
                                                }; openModal = true"
                                                class="snp-workflow-button snp-workflow-button--primary">
                                                Detail / Reviu
                                            </button>
                                        @else
                                            <span class="text-xs text-slate-500">Hanya dapat dibaca</span>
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

        {{-- Modal Detail Surat Reviu --}}
        <div x-show="openDetailModal" x-transition.opacity.duration.180ms data-snp-workflow-modal="detail" x-snp-workflow-modal="openDetailModal"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div @click.outside="openDetailModal = false" class="snp-workflow-dialog snp-workflow-dialog--detail"
                role="dialog" aria-modal="true" aria-labelledby="judul-detail-reviu">

                <header class="snp-workflow-dialog__header">
                    <div>
                        <h2 id="judul-detail-reviu">
                            Detail Reviu SNP
                        </h2>
                        <p class="mt-1 text-sm font-semibold text-slate-500" x-text="detailRecord?.id_snp ?? '-'"></p>
                    </div>

                    <button type="button" @click="openDetailModal = false" data-snp-modal-close aria-label="Tutup detail"
                        class="snp-workflow-button">
                        @include('layouts.sidebar-icon', ['icon' => 'close'])
                    </button>
                </header>

                <div class="snp-workflow-dialog__body">
                    <details class="border-b border-slate-200 pb-3">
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
                                        class="flex w-full items-start gap-3 rounded-xl border px-4 py-3 text-left transition hover:bg-blue-50"
                                        :class="String(selectedDetailButir?.id) === String(butir.id)
                                            ? 'border-blue-300 bg-blue-50'
                                            : 'border-slate-200 bg-white'">
                                        <span
                                            class="mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-full"
                                            :class="butir.selesai ? 'bg-green-100 text-green-600' : 'bg-slate-100 text-slate-400'">
                                            <svg x-show="butir.selesai" class="h-5 w-5" fill="none"
                                                stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                            <span x-show="!butir.selesai" class="text-xs font-bold">-</span>
                                        </span>

                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-bold" style="color: #2377b9;"
                                                x-text="butir.id_butir_snp"></span>
                                            <span class="mt-1 block text-xs leading-relaxed text-slate-600"
                                                x-text="butir.butir_singkat"></span>
                                            <span class="mt-2 inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold text-white"
                                                :style="`background-color: ${butir.tahap === 'tindak_lanjut' ? '#6bb17e' : '#2377b9'}`"
                                                x-text="butir.tahap_label"></span>
                                        </span>
                                    </button>
                                </template>

                                <div x-show="filteredDetailButirs.length === 0"
                                    class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-400">
                                    Butir tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </details>

                    <div class="pt-4">
                        <template x-if="selectedDetailButir">
                            <div class="space-y-5">
                                <div>
                                    <p class="text-2xl font-bold" style="color: #2377b9;"
                                        x-text="selectedDetailButir.id_butir_snp"></p>
                                    <p class="mt-2 text-sm text-slate-500" x-text="selectedDetailButir.tahap_label"></p>
                                </div>

                                <x-snp-butir-preview content-expression="selectedDetailButir.butir_snp" id-expression="selectedDetailButir.id_butir_snp"
                                    items-expression="detailButirs" :expanded="true" context="Reviu SNP" />

                                <div class="grid gap-4 text-sm md:grid-cols-[170px_minmax(0,1fr)]">
                                    <p class="font-bold text-slate-600" x-text="selectedDetailButir.kompilasi_label"></p>
                                    <x-rich-content content-expression="selectedDetailButir.kompilasi" class="leading-relaxed text-slate-700" />

                                    <p class="font-bold text-slate-600">Deliverables Kompilasi</p>
                                    <p class="whitespace-pre-line leading-relaxed text-slate-700"
                                        x-text="selectedDetailButir.kompilasi_deliverables ?? '-'"></p>

                                    <template x-if="selectedDetailButir.tahap === 'tanggapan'">
                                        <p class="font-bold text-slate-600">Pengajuan Tanggal</p>
                                    </template>
                                    <template x-if="selectedDetailButir.tahap === 'tanggapan'">
                                        <p class="text-slate-700">
                                            <span x-text="selectedDetailButir.ubah_tgl ?? 'Tidak Ada'"></span>
                                            <template x-if="selectedDetailButir.status_pengajuan_tgl">
                                                <span>
                                                    -
                                                    <span x-text="selectedDetailButir.status_pengajuan_tgl"></span>
                                                </span>
                                            </template>
                                        </p>
                                    </template>

                                    <template x-if="selectedDetailButir.tahap === 'tindak_lanjut'">
                                        <p class="font-bold text-slate-600">Putaran TL</p>
                                    </template>
                                    <template x-if="selectedDetailButir.tahap === 'tindak_lanjut'">
                                        <p class="text-slate-700" x-text="selectedDetailButir.putaran_tl ?? '-'"></p>
                                    </template>

                                    <p class="font-bold text-slate-600">Status Reviu</p>
                                    <p>
                                        <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold text-white"
                                            :style="`background-color: ${selectedDetailButir.selesai ? '#6bb17e' : '#2377b9'}`"
                                            x-text="selectedDetailButir.status_label"></span>
                                    </p>

                                    <p class="font-bold text-slate-600">Komite</p>
                                    <p class="text-slate-700" x-text="selectedDetailButir.komite"></p>

                                    <template x-if="selectedDetailButir.nomor_surat_direksi">
                                        <div class="contents">
                                            <p class="font-bold text-slate-600" x-text="selectedDetailButir.tahap === 'tanggapan' ? 'Nomor Surat dari Direksi yang Akan Direviu' : 'Nomor Surat dari Direksi'"></p>
                                            <p class="text-slate-700" x-text="selectedDetailButir.nomor_surat_direksi"></p>
                                        </div>
                                    </template>

                                    <template x-if="selectedDetailButir.nomor_surat_reviu || selectedDetailButir.tanggal_surat_reviu || selectedDetailButir.perihal_surat_reviu">
                                        <dl class="space-y-2 text-sm">
                                            <div x-show="selectedDetailButir.nomor_surat_reviu">
                                                <dt class="font-bold text-slate-600">Nomor Surat Reviu</dt>
                                                <dd x-text="selectedDetailButir.nomor_surat_reviu"></dd>
                                            </div>
                                            <div x-show="selectedDetailButir.tanggal_surat_reviu">
                                                <dt class="font-bold text-slate-600">Tanggal Surat Reviu</dt>
                                                <dd x-text="selectedDetailButir.tanggal_surat_reviu"></dd>
                                            </div>
                                            <div x-show="selectedDetailButir.perihal_surat_reviu">
                                                <dt class="font-bold text-slate-600">Perihal Surat</dt>
                                                <dd x-text="selectedDetailButir.perihal_surat_reviu"></dd>
                                            </div>
                                        </dl>
                                    </template>

                                    <p class="font-bold text-slate-600">Hasil Reviu</p>
                                    <x-rich-content content-expression="selectedDetailButir.hasil_review" class="leading-relaxed text-slate-700" />

                                    <p class="font-bold text-slate-600">Deliverables Reviu</p>
                                    <p class="whitespace-pre-line leading-relaxed text-slate-700"
                                        x-text="selectedDetailButir.review_deliverables ?? '-'"></p>
                                </div>
                            </div>
                        </template>

                        <div x-show="!selectedDetailButir"
                            class="rounded-xl border border-dashed border-slate-200 px-4 py-14 text-center text-sm text-slate-400">
                            Belum ada butir pada surat ini.
                        </div>
                    </div>
                </div>

                <footer class="snp-workflow-dialog__footer">
                    <button type="button" @click="openDetailModal = false" class="snp-workflow-button">
                        Tutup
                    </button>
                </footer>
            </div>
        </div>

        {{-- Modal Reviu --}}
        <div x-show="openModal" x-transition.opacity.duration.180ms data-snp-workflow-modal x-snp-workflow-modal="openModal"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div @click.outside="openModal = false" class="snp-workflow-dialog"
                role="dialog" aria-modal="true" aria-labelledby="judul-form-reviu">

                <header class="snp-workflow-dialog__header">
                    <div>
                        <p class="text-sm font-semibold">
                            <span
                                x-text="selectedReview?.tahap_review === 'tindak_lanjut' ? 'Form Reviu Tindak Lanjut' : 'Form Reviu Tanggapan'"></span>
                        </p>

                        <h2 id="judul-form-reviu" class="mt-1">
                            <span x-text="selectedReview?.id_butir_snp"></span>
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            Isi hasil reviu dan ubah status sesuai hasil pemeriksaan.
                        </p>
                    </div>

                    <button type="button" @click="openModal = false" data-snp-modal-close aria-label="Tutup modal"
                        class="snp-workflow-button">
                        @include('layouts.sidebar-icon', ['icon' => 'close'])
                    </button>
                </header>

                <div class="snp-workflow-dialog__body">
                <form method="POST" :action="`/snp/reviu/${selectedReview?.id}`" enctype="multipart/form-data"
                    id="snp-workflow-reviu-form">
                    @csrf
                    <x-snp-butir-preview class="mb-5" content-expression="selectedReview?.butir_snp" id-expression="selectedReview?.id_butir_snp" context="Rujukan reviu SNP" />
                    @method('PATCH')

                    <div class="grid gap-5">
                        @include('layouts.snp.partials.review-letter-fields', ['state' => 'selectedReview'])
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Hasil Reviu
                            </label>
                            <x-snp-butir-editor name="hasil_review" label="Hasil Reviu"
                                content-expression="selectedReview?.hasil_review"
                                record-expression="selectedReview?.record_id"
                                key-expression="openModal ? selectedReview?.id : 'closed'"
                                upload-url-expression="selectedReview?.image_upload_url" />
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Deliverables Reviu
                            </label>
                            <textarea name="deliverables" rows="3" x-model="selectedReview.deliverables"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                placeholder="Opsional. Masukkan deliverables hasil reviu..."></textarea>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Dokumen Reviu
                            </label>

                            <input type="file" name="dokumen"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Memo Reviu (Komite Kepada Ketua Dewas)
                            </label>

                            <input type="file" name="dokumen_memo"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>

                        <div class="grid gap-5 md:grid-cols-2">
                            <template x-if="selectedReview?.tahap_review === 'tanggapan'">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold text-slate-700">
                                        Status Pengajuan Ubah Tanggal
                                    </label>
                                    <select name="status_pengajuan_tgl" x-model="selectedReview.status_pengajuan_tgl"
                                        required
                                        class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                        <option value="pending">Pending</option>
                                        <option value="disetujui">Disetujui</option>
                                        <option value="ditolak">Ditolak</option>
                                    </select>
                                </div>
                            </template>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Status Reviu
                                </label>
                                <select name="status" x-model="selectedReview.status" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="belum_ditanggapi">Belum Ditanggapi</option>
                                    <option value="dalam_proses_reviu_dewas">Dalam Proses Reviu Dewan Pengawas
                                    </option>
                                    <option value="dalam_proses_tindak_lanjut_direksi">Dalam Proses Tindak Lanjut
                                        Direksi</option>
                                    <option value="selesai_tuntas">Selesai Tuntas</option>
                                </select>
                            </div>
                        </div>
                    </div>

                </form>
                </div>
                <x-snp-workflow-form-actions form="snp-workflow-reviu-form" submit="Simpan Reviu" />
            </div>
        </div>
    </div>
</x-app-layout>
