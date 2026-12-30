@php
    $revision = \App\Services\IsianUnitTahapService::enabled($module);
    $compilationFor = fn ($butir) => $revision
        ? $snapshotWorkflow->compilation($butir)
        : $workflow->current($butir->kompilasis, $butir)->firstWhere('tahap_kompilasi', 'tanggapan');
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
            <x-snp-surat-card :group="$group" :open="$grouped ? request()->filled('keyword') : $butirs->count() === 1" :workflow="$grouped">
            @if ($grouped)
                <x-slot:progress>
                    <x-snp-surat-progress :total="$group['items']->count()" :complete="$complete"
                        label="Progres kompilasi butir yang ditampilkan" completed-label="butir dikompilasi"
                        remaining-label="belum dikirim" pending-label="Belum Dikompilasi" complete-label="Terkirim ke Reviu" />
                </x-slot:progress>
            @endif
            <div class="overflow-x-auto">
                <table @class(['snp-workflow-table' => $grouped, 'min-w-full divide-y divide-slate-200' => ! $grouped])
                    @if ($grouped) role="table" aria-label="Butir kompilasi {{ $group['record']?->nomor_surat }}" @endif>
                    <thead class="bg-slate-50">
                        <tr>
                            @foreach ([$grouped ? 'Butir SNP' : 'Informasi Surat', 'Tanggapan Unit', 'Hasil Kompilasi', 'Aksi'] as $heading)
                                <th @if ($grouped) scope="col" @endif class="px-6 py-4 text-left text-xs font-bold uppercase text-slate-600">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody @class(['divide-y divide-slate-100' => ! $grouped])>
                        @forelse ($group['items'] as $butir)
                            @php
                                $butirWorkflow = app(\App\Services\IsianUnitTahapService::class);
                                $perButir = $butirWorkflow->usesButirWorkflow($butir);
                                $stage = $revision ? $snapshotWorkflow->stage($butir) : null;
                                $stageType = $stage?->tahap_proses === \App\Enums\TahapProses::TindakLanjut ? 'tindak_lanjut' : 'tanggapan';
                                $stageLabel = $revision ? $snapshotWorkflow->label($butir) : $workflow->roundLabel($butir);
                                $roundId = $revision ? ($stage?->putaran_asal_id ?? $workflow->roundId($butir)) : $workflow->roundId($butir);
                                $compilation = $grouped ? $compilations->get($butir->id) : $compilationFor($butir);
                                $unitIds = $butir->butirPics->whereIn('jenis_pic', ['utama', 'pendukung'])->pluck('unit_kerja_id')->filter()->unique();
                                $responses = $revision ? $snapshotWorkflow->sources($butir) : $workflow->current($butir->tanggapanAktif, $butir);
                                $answered = $responses->pluck('unit_kerja_id')->filter()->unique();
                                $canCompile = $workflow->canCompile(auth()->user(), $butir);
                                $compilationStatus = $compilation?->status ?? 'belum_dikompilasi';
                                $compilationLabel = $statusOptions[$compilationStatus] ?? $compilation?->status;
                                $foldUnits = $grouped && $responses->count() > 2;
                                $payload = [
                                    'preview' => $previewBahan[$butir->id],
                                    'action' => route($module.'.kompilasi.store', $butir), 'putaran_id' => $roundId,
                                    'tahap_id' => $stage?->id, 'tahap_kompilasi' => $stageType,
                                    'butir_id' => $butir->{'id_butir_'.$module}, 'butir' => $butir->{'butir_'.$module},
                                    'round_label' => $stageLabel, 'record_id' => $butir->record->id,
                                    'hasil_kompilasi' => $compilation?->hasil_kompilasi ?? '', 'deliverables' => $compilation?->deliverables ?? '',
                                    ...($grouped && $stageType === 'tanggapan' ? [
                                        'nomor_surat_direksi' => $compilation?->nomor_surat_direksi ?? '',
                                        'tanggal_surat' => $compilation?->tanggal_surat?->toDateString() ?? '',
                                        'perihal_surat' => $compilation?->perihal_surat ?? '',
                                    ] : []),
                                    'ubah_tgl' => $compilation?->ubah_tgl?->format('Y-m-d') ?? '',
                                    'alasan_pengajuan_tgl' => $compilation?->alasan_pengajuan_tgl ?? '',
                                    'image_upload_url' => route($module.'.kompilasi.images.store', ['butir' => $butir, 'putaran_id' => $roundId]
                                        + ($revision ? ['tahap_id' => $stage?->id, 'tahap_kompilasi' => $stageType] : []), false),
                                ];
                            @endphp
                            <tr @if ($grouped)
                                data-snp-butir-search="{{ $butir->id_butir_snp.' '.app(\App\Services\SnpButirContent::class)->plain($butir->butir_snp) }}"
                                x-show="matchesButir($el)"
                            @endif>
                                <td class="px-6 py-5 align-top">
                                    @if ($grouped)
                                        <p class="snp-workflow-item-id">{{ $butir->id_butir_snp }}</p>
                                        <span class="snp-workflow-badge snp-workflow-mobile-status" data-status="{{ $compilationStatus }}">{{ $compilationLabel }}</span>
                                        <x-butir-preview class="mt-2" :content="$butir->butir_snp" :butir-id="$butir->id_butir_snp" />
                                    @else
                                        <p class="font-bold text-blue-700">{{ $butir->record->nomor_surat }}</p>
                                    @endif
                                    @if ($perButir && $butir->closed_review_id)
                                        <p class="mt-2 text-xs font-semibold text-blue-700">Butir ditutup · {{ app(\App\Services\SnpButirWorkflow::class)->closedLabel($butir) }}</p>
                                    @elseif (!$perButir && $butir->record->closed_at)
                                        <p class="mt-2 text-xs font-semibold text-blue-700">Close: {{ \App\Enums\SuratStatus::labelFor($butir->record->status) }} · {{ $butir->record->closed_at->format('d/m/Y H:i') }}.</p>
                                        <p class="mt-1 text-xs text-slate-500">Bahan kompilasi terkunci. Tanggapan setelah penutupan tersedia melalui Detail di halaman Tanggapan.</p>
                                    @endif
                                    <p class="mt-2 text-xs text-slate-600">@unless ($grouped){{ $butir->{'id_butir_'.$module} }} · @endunless{{ $stageLabel }}</p>
                                    @if ($revision)
                                        <x-surat-tenggat :record="$butir->record" :stage="$stage" :butir="$butir" :show-label="!$grouped || $stage === null" />
                                    @endif
                                    @unless ($grouped)
                                        <x-butir-preview class="mt-3" :content="$butir->{'butir_'.$module}" :butir-id="$butir->{'id_butir_'.$module}" />
                                    @endunless
                                </td>
                                <td class="px-6 py-5 align-top text-sm text-slate-700">
                                    @if ($grouped)<span class="snp-workflow-mobile-label" aria-hidden="true">Tanggapan Unit</span>@endif
                                    <p @class(['font-semibold', 'snp-kompilasi__unit-count' => $grouped])>
                                        @if ($grouped && $unitIds->isEmpty())
                                            Belum ada unit yang ditugaskan.
                                        @else
                                            {{ $answered->intersect($unitIds)->count() }} dari {{ $unitIds->count() }} unit telah menanggapi
                                        @endif
                                    </p>
                                    @if ($foldUnits)
                                        <details class="snp-workflow-unit">
                                            <summary>Rincian isian unit</summary>
                                    @endif
                                    @forelse ($responses as $response)
                                        <details @class(['snp-workflow-unit' => $grouped, 'mt-3' => ! $grouped])>
                                            <summary class="cursor-pointer font-semibold">{{ $response->unitKerja?->nama_unit ?? 'Unit pengisi belum teridentifikasi (data lama)' }}</summary>
                                            <p class="mt-2 text-xs text-slate-500">{{ $response->creator?->name ?? '-' }} · {{ $response->created_at?->format('d/m/Y H:i') ?? '-' }}</p>
                                            @php($responseContent = $response->getTable() === 'tb_tindak_lanjut' ? $response->tindak_lanjut : $response->tanggapan)
                                            @if ($grouped)
                                                <x-rich-content :content="$responseContent" class="mt-2" />
                                            @else
                                                <p class="mt-2 whitespace-pre-line">{{ $responseContent }}</p>
                                            @endif
                                            <p class="mt-2">Deliverables: {{ $response->deliverables ?? '-' }}</p>
                                            @if ($response instanceof \App\Models\SnpTanggapan)
                                                @include('layouts.snp.partials.letter-details', ['details' => [
                                                    'Nomor Memo' => $response->nomor_surat_direksi,
                                                    'Tanggal Memo dari Direksi' => $response->tanggal_surat_direksi?->format('d/m/Y'),
                                                    'Perihal Memo' => $response->perihal_memo,
                                                ]])
                                            @endif
                                            @if ($revision && $response->submitted_after_compilation_at !== null)
                                                <p class="mt-2 text-xs font-semibold text-amber-800">Tidak termasuk kompilasi</p>
                                            @endif
                                            @if ($revision && $response->changed_after_compilation_at !== null)
                                                <p class="mt-2 text-xs text-amber-800">Diubah setelah kompilasi</p>
                                            @endif
                                        </details>
                                    @empty
                                        <p class="mt-3 text-slate-500">Belum ada tanggapan pada putaran ini.</p>
                                    @endforelse
                                    @if ($foldUnits)</details>@endif
                                </td>
                                <td class="px-6 py-5 align-top text-sm">
                                    @if ($grouped)
                                        <span class="snp-workflow-mobile-label" aria-hidden="true">Hasil Kompilasi</span>
                                        <p class="snp-workflow-badge snp-workflow-desktop-status" data-status="{{ $compilationStatus }}">{{ $compilationLabel }}</p>
                                    @else
                                        <p class="font-semibold text-slate-600">{{ $compilationLabel }}</p>
                                    @endif
                                    @if ($grouped && $stageType === 'tanggapan')
                                        @include('layouts.snp.partials.letter-details', ['details' => [
                                            'Nomor Surat Dari Direksi' => $compilation?->nomor_surat_direksi,
                                            'Tanggal Surat' => $compilation?->tanggal_surat?->format('d/m/Y'),
                                            'Perihal Surat' => $compilation?->perihal_surat,
                                        ]])
                                    @endif
                                    @if (! $grouped || $compilation?->hasil_kompilasi || $compilation?->deliverables)
                                        <x-snp-workflow-preview :enabled="$grouped" :expandable="!$canCompile" label="hasil kompilasi">
                                            <x-rich-content :content="$compilation?->hasil_kompilasi" :preview-images="$grouped" :class="!$grouped ? 'mt-3' : ''" />
                                            <p @class(['whitespace-pre-line', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>{{ $compilation?->deliverables ?? '-' }}</p>
                                        </x-snp-workflow-preview>
                                    @elseif ($grouped)
                                        <p class="mt-2 text-slate-500">Belum ada hasil kompilasi.</p>
                                    @endif
                                    @if ($compilation?->dokumen)
                                        <a @class(['inline-block text-blue-700 underline', 'snp-workflow-link mt-2' => $grouped, 'mt-3' => ! $grouped])
                                            href="{{ route($module.'.kompilasi.dokumen', $compilation) }}">Dokumen Kompilasi</a>
                                    @endif
                                </td>
                                <td class="px-6 py-5 align-top">
                                    @if ($canCompile)
                                        <button type="button" data-kompilasi-putaran @click="openMaterialModal(@js($payload))"
                                            @class(['snp-workflow-button snp-workflow-button--primary snp-kompilasi__action' => $grouped, 'rounded-xl bg-amber-500 px-4 py-2 text-sm font-bold text-white' => ! $grouped])>Kompilasi</button>
                                    @elseif ($compilation instanceof \App\Models\SnpKompilasi && $compilation->canEditLetter(auth()->user()))
                                        @include('layouts.snp.partials.edit-compilation-letter-button')
                                    @else
                                        <span @class(['snp-kompilasi__read-only' => $grouped, 'text-xs text-slate-500' => ! $grouped])>Hanya dapat dibaca</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-10 text-center text-slate-500">Belum ada butir yang dapat ditampilkan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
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
