<x-app-layout>
    <div data-workflow-page x-data="reviuBahanPage({ status: 'belum_ditanggapi', deliverables: '', status_pengajuan_tgl: 'pending' })"
        @if ($grouped) @keydown.escape.window="if (!$event.target.closest?.('dialog[open]')) openModal = false"
        @else @keydown.escape.window="openModal = false" @endif
        @class(['snp-workflow' => $grouped, 'snp-workflow--letters' => $perButir, 'space-y-6' => ! $grouped])>
        @if ($grouped)
            <x-snp-workflow-header :title="$revision ? 'Reviu Tanggapan dan Tindak Lanjut SNP' : 'Reviu Tanggapan SNP'"
                description="Periksa bahan kompilasi dan catat keputusan reviu untuk setiap butir pada putarannya." />
        @else
        <div class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
            <p class="text-sm font-semibold text-blue-700">{{ $moduleLabel }}</p>
            <h1 class="mt-2 text-3xl font-bold text-slate-800">Reviu Tanggapan{{ $revision ? ' & Tindak Lanjut' : '' }} {{ strtoupper($module) }}</h1>
            <p class="mt-2 text-sm text-slate-500">Reviu dilakukan oleh komite berwenang atas kompilasi pada tahap dan putaran yang sedang diproses.</p>
        </div>
        @endif
        @if (session('success'))
            <p role="status" class="rounded-xl bg-green-50 p-4 text-green-700" data-snp-workflow-success>{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-red-50 p-4 text-red-700" data-snp-workflow-errors>
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
        @unless ($grouped)
        @include('layouts.'.$module.'.partials.filter-lanjutan', [
            'action' => route($module.'.reviu.index'), 'statusOptions' => $statusOptions,
            'keywordPlaceholder' => 'Cari nomor surat, ID butir, kompilasi, atau hasil reviu...',
        ])
        @endunless
        <x-snp-surat-list :paginator="$reviews" :action="route($module.'.reviu.index')" :grouped="$grouped" :enhanced="$perButir"
            :filter-fields="['status', 'tahap_review', 'komite_id', 'keterlambatan', 'direktorat_id', 'unit_kerja_utama_id', 'unit_kerja_pendukung_id', 'cluster_id', 'sub_cluster_id', 'tanggal_mulai', 'tanggal_selesai']">
        @if ($grouped)
            <x-slot:filters>
                @include('layouts.snp.partials.filter-lanjutan', [
                    'action' => route('snp.reviu.index'), 'statusOptions' => $statusOptions,
                    'embedded' => true, 'externalSearch' => true, 'showReviewStage' => true, 'pageSize' => $reviews->perPage(),
                ])
            </x-slot:filters>
        @endif
        <div @class(['space-y-3' => $grouped, 'overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm' => !$grouped])>
            @foreach ($grouped ? $reviews : [['record' => null, 'items' => $reviews]] as $group)
            <x-snp-surat-card :group="$group" :open="! $deferred && $reviews->count() === 1" :workflow="$grouped" :deferred="$deferred">
                @unless ($deferred)
                    @include('layouts.partials.reviu-putaran-table')
                @endunless
            </x-snp-surat-card>
            @endforeach
            @unless ($grouped)
                <div class="border-t p-4">@include('layouts.partials.compact-pagination', ['paginator' => $reviews])</div>
            @endunless
        </div>
        </x-snp-surat-list>
        <div x-show="openModal" style="display: none;" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            @if ($grouped) x-transition.opacity.duration.180ms data-snp-workflow-modal x-snp-workflow-modal="openModal"
            @else x-transition.opacity @endif>
            <div @class(['snp-workflow-dialog' => $grouped, 'w-full max-w-3xl rounded-2xl bg-white p-6 shadow-2xl' => ! $grouped])
                role="dialog" aria-modal="true" aria-labelledby="judul-dialog-reviu">
                <div @class(['snp-workflow-dialog__header' => $grouped, 'mb-5 flex justify-between gap-4' => ! $grouped])>
                    <div>
                        <h2 id="judul-dialog-reviu" class="text-xl font-bold text-slate-800"
                            x-text="selected.is_correction ? 'Edit Reviu' : @js($revision ? 'Reviu Tanggapan & Tindak Lanjut' : 'Reviu Tanggapan')">Reviu</h2>
                        <p data-workflow-context class="mt-1 text-sm text-slate-500" x-text="selected.butir_id + ' · ' + selected.round_label"></p>
                    </div>
                    <button type="button" @click="openModal = false" aria-label="Tutup modal" @if ($grouped) data-snp-modal-close @endif
                        @class(['snp-workflow-button' => $grouped, 'text-2xl text-slate-500' => ! $grouped])>&times;</button>
                </div>
                @if ($grouped)<div class="snp-workflow-dialog__body">@endif
                @include('layouts.partials.reviu-bahan-preview', ['showCompilation' => true])
                <form method="POST" :action="selected.action" enctype="multipart/form-data" data-reviu-form
                    @if ($grouped) id="snp-workflow-reviu-form" @endif
                    @if ($perButir) @submit="$dispatch('snp-surat-submitting')" @endif>
                    @csrf
                    @method('PATCH')
                    @if ($module === 'snp')
                        <template x-if="selected.is_correction">
                            <input type="hidden" name="versi_reviu" :value="selected.versi_reviu">
                        </template>
                    @endif
                    <x-butir-preview class="mb-5" content-expression="selected.butir" id-expression="selected.butir_id" />
                    @if ($module === 'snp')
                        <div class="mb-5">
                            @include('layouts.snp.partials.review-letter-fields', [
                                'state' => 'selected', 'allStages' => true,
                                'dateRequiredExpression' => \Illuminate\Support\Js::from(\App\Models\SnpReview::CLOSING_STATUSES)
                                    .'.includes(selected.status) && (!selected.is_correction || selected.status !== selected.status_awal || selected.has_review_date)',
                            ])
                        </div>
                    @endif
                    <label class="mb-2 block text-sm font-semibold">Hasil Reviu</label>
                    <x-snp-butir-editor name="hasil_review" label="Hasil Reviu" :module="$module"
                        content-expression="selected.hasil_review" record-expression="selected.record_id"
                        key-expression="openModal ? selected.image_upload_url : 'closed'" upload-url-expression="selected.image_upload_url"
                        allow-empty-expression="selected.is_correction && !selected.has_review_result" />
                    <label class="mb-2 mt-5 block text-sm font-semibold">Deliverables Reviu</label>
                    <textarea name="deliverables" rows="3" x-model="selected.deliverables" class="w-full rounded-xl border-slate-300"></textarea>
                    @foreach ($module === 'snp' ? ['dokumen' => 'Dokumen Reviu', 'dokumen_memo' => 'Memo Reviu (Komite Kepada Ketua Dewas)'] : ['dokumen' => 'Dokumen Reviu'] as $field => $label)
                        <label for="reviu-{{ $field }}" class="mb-2 mt-5 block text-sm font-semibold">{{ $label }}</label>
                        @if ($module === 'snp')
                            <template x-if="selected.is_correction && selected.attachments[@js($field)]">
                                <div class="mb-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                    <a :href="selected.attachments[@js($field)]" target="_blank" rel="noopener" class="text-blue-700 underline">Lihat berkas saat ini</a>
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" name="lepas_{{ $field }}" value="1" x-model="selected.remove_attachment[@js($field)]" class="rounded border-slate-300">
                                        Lepas berkas dari reviu
                                    </label>
                                </div>
                            </template>
                        @endif
                        <input id="reviu-{{ $field }}" type="file" name="{{ $field }}" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                            :disabled="selected.is_correction === true && selected.remove_attachment[@js($field)]" class="w-full rounded-xl border p-3 disabled:opacity-50">
                    @endforeach
                    <p class="mt-1 text-xs text-slate-500">PDF, Word, Excel, JPG, PNG. Maksimal 5 MB per berkas.</p>
                    <template x-if="!selected.is_correction && selected.ubah_tgl{{ $revision ? ' && selected.can_decide_date' : '' }}">
                        <div class="mt-5">
                            <label class="mb-2 block text-sm font-semibold" x-text="'Pengajuan Jatuh Tempo: ' + selected.ubah_tgl"></label>
                            <select name="status_pengajuan_tgl" x-model="selected.status_pengajuan_tgl" class="w-full rounded-xl border-slate-300">
                                <option value="pending">Pending</option><option value="disetujui">Disetujui</option><option value="ditolak">Ditolak</option>
                            </select>
                            @if ($revision)
                                <p class="mt-2 text-xs text-slate-500" x-text="'Alasan pengajuan: ' + selected.date_proposal_reason"></p>
                                <label class="mt-3 block text-sm font-semibold">Alasan keputusan tanggal
                                    <textarea name="alasan_keputusan_tgl" x-model="selected.alasan_keputusan_tgl" :required="['disetujui', 'ditolak'].includes(selected.status_pengajuan_tgl)" maxlength="2000" rows="2" class="mt-2 w-full rounded-xl border-slate-300"></textarea>
                                </label>
                            @endif
                        </div>
                    </template>
                    <div x-show="!selected.is_correction || selected.can_change_status">
                        <label for="status-reviu" class="mb-2 mt-5 block text-sm font-semibold">Status Reviu</label>
                        <select id="status-reviu" name="status" x-model="selected.status" :disabled="selected.is_correction === true && !selected.can_change_status"
                            required class="w-full rounded-xl border-slate-300">
                            @foreach ($statusOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    @if ($module === 'snp')
                        <div x-show="selected.is_correction && !selected.can_change_status" class="mt-5 text-sm">
                            <p class="font-semibold">Status Reviu</p>
                            <p class="mt-2" x-text="selected.status_label_awal"></p>
                            <p class="mt-1 text-slate-500">Status terkunci karena putaran sudah berlanjut atau bahan reviu perlu diperiksa.</p>
                        </div>
                    @endif
                    @if ($revision)
                        <template x-if="selected.status === 'tindak_lanjut_belum_sesuai' && (!selected.is_correction || selected.status !== selected.status_awal)">
                            <div class="mt-5 rounded-xl border border-blue-100 bg-blue-50 p-4" data-next-deadline>
                                <label class="block text-sm font-semibold">Jatuh Tempo Tindak Lanjut Putaran Berikutnya
                                    <input type="date" name="jatuh_tempo_tl" x-model="selected.jatuh_tempo_tl" required min="{{ now('Asia/Jakarta')->addDay()->toDateString() }}" class="mt-2 w-full rounded-xl border-slate-300">
                                </label>
                                <p class="mt-2 text-xs text-slate-600">Saran sistem: tanggal reviu +14 hari kalender. Batas berlaku hingga pukul 23.59 WIB.</p>
                                <label class="mt-3 block text-sm font-semibold">Alasan penetapan tanggal
                                    <textarea name="alasan_jatuh_tempo" x-model="selected.alasan_jatuh_tempo" :required="selected.jatuh_tempo_tl !== selected.suggested_date" rows="2" maxlength="2000" class="mt-2 w-full rounded-xl border-slate-300"></textarea>
                                </label>
                                <p class="mt-1 text-xs text-slate-600">Wajib diisi jika tanggal berbeda dari saran sistem.</p>
                            </div>
                        </template>
                    @endif
                    @unless ($grouped)
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" @click="openModal = false" class="rounded-xl border px-4 py-2">Batal</button>
                        <button type="submit" x-text="selected.is_correction ? 'Simpan Perubahan' : 'Simpan Reviu'" class="rounded-xl bg-blue-700 px-4 py-2 font-semibold text-white">Simpan Reviu</button>
                    </div>
                    @endunless
                </form>
                @if ($grouped)
                    </div>
                    <x-snp-workflow-form-actions form="snp-workflow-reviu-form" submit="Simpan Reviu"
                        submit-expression="selected.is_correction ? 'Simpan Perubahan' : 'Simpan Reviu'" />
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
