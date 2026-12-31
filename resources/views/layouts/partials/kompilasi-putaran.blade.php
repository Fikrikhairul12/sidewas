@php
    $filterFields = ['status', 'direktorat_id', 'unit_kerja_utama_id', 'unit_kerja_pendukung_id', 'komite_id', 'cluster_id', 'sub_cluster_id'];
    if ($revision) {
        $filterFields[] = 'keterlambatan';
    }
@endphp
<x-app-layout :compact-header="$revision">
    <div data-workflow-page x-data="reviuBahanPage({ deliverables: '', ubah_tgl: '' })"
        @if ($grouped) @keydown.escape.window="if (!$event.target.closest?.('dialog[open]')) openModal = false"
        @else @keydown.escape.window="openModal = false" @endif
        @class(['snp-workflow snp-workflow--letters snp-kompilasi' => $grouped, 'space-y-6' => ! $grouped])>
        @if ($grouped)
            <x-snp-workflow-header :title="$revision ? 'Kompilasi Tanggapan dan Tindak Lanjut SNP' : 'Kompilasi Tanggapan SNP'"
                description="Rangkum isian unit kerja dan kirim kompilasi ke reviu Dewas. Kompilasi dapat dikirim sebelum seluruh unit mengisi."
                :show-eyebrow="false" />
        @else
        <div class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
            <p class="text-sm font-semibold text-blue-700">{{ $moduleLabel }}</p>
            <h1 class="mt-2 text-3xl font-bold text-slate-800">Kompilasi {{ $revision ? 'Tanggapan dan Tindak Lanjut' : 'Tanggapan' }} {{ strtoupper($module) }}</h1>
            <p class="mt-2 text-sm text-slate-500">Kompilasi dapat dikirim ke reviu tanpa menunggu seluruh unit kerja mengisi tanggapan.</p>
        </div>
        @endif
        @if (session('success'))
            <p role="status" @class(['snp-workflow-notice snp-workflow-notice--success' => $grouped, 'rounded-xl bg-green-50 p-4 text-green-700' => ! $grouped])
                @if ($grouped) data-snp-workflow-success @endif>{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" @class(['snp-workflow-notice snp-workflow-notice--error' => $grouped, 'rounded-xl bg-red-50 p-4 text-red-700' => ! $grouped])
                @if ($grouped) data-snp-workflow-errors @endif>
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
        @unless ($grouped)
        @include('layouts.'.$module.'.partials.filter-lanjutan', [
            'action' => route($module.'.kompilasi.index'), 'statusOptions' => $statusOptions,
            'keywordPlaceholder' => 'Cari nomor surat, ID butir, perihal, atau tanggapan...',
        ])
        @endunless
        <x-snp-surat-list :paginator="$butirs" :action="route($module.'.kompilasi.index')" :grouped="$grouped" :enhanced="$grouped" :filter-fields="$filterFields">
        @if ($grouped)
            <x-slot:filters>
                @include('layouts.snp.partials.filter-lanjutan', [
                    'action' => route('snp.kompilasi.index'), 'statusOptions' => $statusOptions,
                    'embedded' => true, 'externalSearch' => true, 'showDates' => false, 'pageSize' => $butirs->perPage(),
                ])
            </x-slot:filters>
        @endif
        <div @class(['space-y-3' => $grouped, 'overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm' => !$grouped])>
            @foreach ($grouped ? $butirs : [['record' => null, 'items' => $butirs]] as $group)
            @if ($grouped)
                @php
                    $compilations = $group['items']->mapWithKeys(fn ($butir) => [$butir->id => $compilationFor($butir)]);
                    $complete = $compilations->where('status', 'dalam_proses_reviu_dewas')->count();
                @endphp
            @endif
            <x-snp-surat-card :group="$group" :open="$grouped ? request()->filled('keyword') : $butirs->count() === 1" :workflow="$grouped" :deferred="$deferred">
            @if ($grouped)
                <x-slot:progress>
                    <x-snp-surat-progress :total="$group['items']->count()" :complete="$complete"
                        label="Progres kompilasi butir yang ditampilkan" completed-label="butir dikompilasi"
                        remaining-label="belum dikirim" pending-label="Belum Dikompilasi" complete-label="Terkirim ke Reviu" />
                </x-slot:progress>
            @endif
            @unless ($deferred)
                @include('layouts.partials.kompilasi-putaran-table')
            @endunless
            </x-snp-surat-card>
            @endforeach
            @unless ($grouped)
                <div class="border-t p-4">@include('layouts.partials.compact-pagination', ['paginator' => $butirs])</div>
            @endunless
        </div>
        </x-snp-surat-list>
        <div x-show="openModal" style="display: none;" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            @if ($grouped) x-transition.opacity.duration.180ms data-snp-workflow-modal x-snp-workflow-modal="openModal"
            @else x-transition.opacity @endif>
            <div @class(['snp-workflow-dialog snp-kompilasi__dialog' => $grouped, 'w-full max-w-3xl rounded-2xl bg-white p-6 shadow-2xl' => ! $grouped])
                @if ($grouped)
                    x-data="{ submitting: false }" @pageshow.window="submitting = false"
                    @submit="if (!$event.defaultPrevented) { submitting = true; $dispatch('snp-surat-submitting') }"
                @endif
                role="dialog" aria-modal="true" aria-label="Kompilasi tanggapan">
                <div @class(['snp-workflow-dialog__header' => $grouped, 'mb-5 flex justify-between gap-4' => ! $grouped])>
                    <div>
                        <h2 class="text-xl font-bold text-slate-800">{{ $revision ? 'Kompilasi Bahan' : 'Kompilasi Tanggapan' }}</h2>
                        <p data-workflow-context class="mt-1 text-sm text-slate-500" x-text="selected.butir_id + ' · ' + selected.round_label"></p>
                        <p class="mt-2 text-sm text-slate-500">Setelah dikirim, hasil kompilasi dikunci sebagai bahan reviu.</p>
                    </div>
                    <button type="button" @click="openModal = false" aria-label="Tutup modal" @if ($grouped) data-snp-modal-close @endif
                        @class(['snp-workflow-button' => $grouped, 'text-2xl text-slate-500' => ! $grouped])>&times;</button>
                </div>
                @if ($grouped)<div class="snp-workflow-dialog__body">@endif
                @include('layouts.partials.reviu-bahan-preview', ['showCompilation' => false])
                <form method="POST" :action="selected.action" enctype="multipart/form-data" data-kompilasi-form
                    @if ($grouped) id="snp-workflow-kompilasi-form" :aria-busy="submitting" @endif>
                    @csrf
                    <input type="hidden" name="tahap_kompilasi" :value="selected.tahap_kompilasi ?? 'tanggapan'">
                    @if ($revision)
                        <input type="hidden" name="tahap_id" :value="selected.tahap_id ?? ''">
                    @endif
                    <input type="hidden" name="putaran_id" :value="selected.putaran_id ?? ''">
                    <x-butir-preview class="mb-5" content-expression="selected.butir" id-expression="selected.butir_id" />
                    @if ($grouped)
                        <template x-if="selected.tahap_kompilasi === 'tanggapan'">
                            <div class="mb-5">
                                @include('layouts.snp.partials.letter-fields', [
                                    'state' => 'selected',
                                    'numberField' => 'nomor_surat_direksi', 'numberLabel' => 'Nomor Surat Dari Direksi',
                                    'dateField' => 'tanggal_surat', 'dateLabel' => 'Tanggal Surat',
                                ])
                            </div>
                        </template>
                    @endif
                    <label class="mb-2 block text-sm font-semibold">Hasil Kompilasi</label>
                    <x-snp-butir-editor name="hasil_kompilasi" label="Hasil Kompilasi" :module="$module"
                        content-expression="selected.hasil_kompilasi" record-expression="selected.record_id"
                        key-expression="openModal ? selected.image_upload_url : 'closed'" upload-url-expression="selected.image_upload_url" />
                    <label class="mb-2 mt-5 block text-sm font-semibold">Deliverables Kompilasi</label>
                    <textarea name="deliverables" rows="3" x-model="selected.deliverables" class="w-full rounded-xl border-slate-300"></textarea>
                    <template x-if="{{ \App\Services\IsianUnitTahapService::enabled($module) ? "selected.tahap_kompilasi === 'tindak_lanjut'" : 'true' }}">
                        <div>
                            <label class="mb-2 mt-5 block text-sm font-semibold">Pengajuan Ubah Tanggal Jatuh Tempo</label>
                            <input type="date" name="ubah_tgl" x-model="selected.ubah_tgl" class="w-full rounded-xl border-slate-300">
                            @if (\App\Services\IsianUnitTahapService::enabled($module))
                                <label class="mb-2 mt-3 block text-sm font-semibold">Alasan pengajuan perubahan tanggal</label>
                                <textarea name="alasan_pengajuan_tgl" x-model="selected.alasan_pengajuan_tgl" :required="!!selected.ubah_tgl" rows="2" maxlength="2000" class="w-full rounded-xl border-slate-300"></textarea>
                            @endif
                        </div>
                    </template>
                    <label class="mb-2 mt-5 block text-sm font-semibold">Dokumen Kompilasi</label>
                    <input type="file" name="dokumen" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" class="w-full rounded-xl border p-3">
                    <p class="mt-1 text-xs text-slate-500">PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.</p>
                    @unless ($grouped)
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" @click="openModal = false" class="rounded-xl border px-4 py-2">Batal</button>
                        <button type="submit" class="rounded-xl bg-blue-700 px-4 py-2 font-semibold text-white">Simpan &amp; Kirim ke Reviu Dewas</button>
                    </div>
                    @endunless
                </form>
                @if ($grouped)
                    </div>
                    <x-snp-workflow-form-actions form="snp-workflow-kompilasi-form" submit="Simpan dan Kirim ke Reviu Dewas"
                        submit-expression="submitting ? 'Mengirim…' : 'Simpan dan Kirim ke Reviu Dewas'" busy-expression="submitting" />
                @endif
            </div>
        </div>
        @if ($module === 'snp' && auth()->user()->isSuperAdmin())
            @include('layouts.snp.partials.edit-compilation-letter-modal')
        @endif
    </div>
</x-app-layout>
