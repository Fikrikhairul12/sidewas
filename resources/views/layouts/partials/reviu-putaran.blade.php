<x-app-layout>
    <div data-workflow-page x-data="reviuBahanPage({ status: 'belum_ditanggapi', deliverables: '', status_pengajuan_tgl: 'pending' })"
        @if ($grouped) @keydown.escape.window="if (!$event.target.closest?.('dialog[open]')) openModal = false"
        @else @keydown.escape.window="openModal = false" @endif
        @class(['snp-workflow' => $grouped, 'space-y-6' => ! $grouped])>
        @if ($grouped)
            <x-snp-workflow-header :title="\App\Services\IsianUnitTahapService::enabled($module) ? 'Reviu Tanggapan dan Tindak Lanjut SNP' : 'Reviu Tanggapan SNP'"
                description="Periksa bahan kompilasi dan catat keputusan reviu untuk setiap butir pada putarannya." />
        @else
        <div class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
            <p class="text-sm font-semibold text-blue-700">{{ $moduleLabel }}</p>
            <h1 class="mt-2 text-3xl font-bold text-slate-800">Reviu Tanggapan{{ \App\Services\IsianUnitTahapService::enabled($module) ? ' & Tindak Lanjut' : '' }} {{ strtoupper($module) }}</h1>
            <p class="mt-2 text-sm text-slate-500">Reviu dilakukan oleh komite berwenang atas kompilasi pada tahap dan putaran yang sedang diproses.</p>
        </div>
        @endif
        @if (session('success'))
            <p role="status" class="rounded-xl bg-green-50 p-4 text-green-700">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-red-50 p-4 text-red-700">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
        @unless ($grouped)
        @include('layouts.'.$module.'.partials.filter-lanjutan', [
            'action' => route($module.'.reviu.index'), 'statusOptions' => $statusOptions,
            'keywordPlaceholder' => 'Cari nomor surat, ID butir, kompilasi, atau hasil reviu...',
        ])
        @endunless
        <x-snp-surat-list :paginator="$reviews" :action="route($module.'.reviu.index')" :grouped="$grouped">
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
            <x-snp-surat-card :group="$group" :open="$reviews->count() === 1" :workflow="$grouped">
            <div class="overflow-x-auto">
                <table @class(['snp-workflow-table' => $grouped, 'min-w-full divide-y divide-slate-200' => ! $grouped])
                    @if ($grouped) role="table" aria-label="Butir reviu {{ $group['record']?->nomor_surat }}" @endif>
                    <thead class="bg-slate-50"><tr>
                        @foreach ([$grouped ? 'Butir SNP' : 'Informasi Surat', 'Bahan Reviu', 'Hasil Reviu', 'Aksi'] as $heading)
                            <th @if ($grouped) scope="col" @endif class="px-6 py-4 text-left text-xs font-bold uppercase text-slate-600">{{ $heading }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($group['items'] as $review)
                            @php
                                $materials = $previewBahan[$review->id];
                                $perButir = $module === 'snp' && \App\Services\SnpButirWorkflow::enabled();
                                $nomorDariKompilasi = $module === 'snp' ? $review->nomorSuratDireksiDariKompilasi() : null;
                                $nomorSuratDireksi = $nomorDariKompilasi ?? ($perButir
                                    ? app(\App\Services\SnpButirWorkflow::class)->reviewLetterNumber($review)
                                    : ($module === 'snp' ? $review->nomor_surat_direksi : null));
                                $isInitialSnp = $module === 'snp' && $review->tahap_review === 'tanggapan';
                                $correction = $perButir ? app(\App\Services\SnpReviewCorrection::class) : null;
                                $canCorrect = $correction?->canCorrect(auth()->user(), $review) ?? false;
                                $canReview = $workflow->canReview(auth()->user(), $review);
                                $reviewLabel = \App\Enums\ReviuStatus::labelFor($review->status);
                                $revised = \App\Services\IsianUnitTahapService::enabled($module);
                                $compilation = $materials['compilation'] !== null ? $review->kompilasiPutaran : null;
                                $legacySource = $review->tahap_review === 'tindak_lanjut' ? $review->tindakLanjut : $review->tanggapan;
                                $number = $review->putaran?->nomor_putaran;
                                $roundLabel = $perButir && $review->tahapProses
                                    ? app(\App\Services\ReviuTahapService::class)->label($review->tahapProses, $review->butir)
                                    : ($materials['round_label'] ?? ($number ? 'Putaran '.$number : 'Putaran awal'));
                                $butirContent = $materials['butir_content'] ?? $review->butir?->{'butir_'.$module} ?? '';
                                $payload = [
                                    'preview' => $materials,
                                    'id' => $review->id, 'action' => route($module.'.reviu.update', $review),
                                    'butir_id' => $review->{'id_butir_'.$module}, 'butir' => $butirContent,
                                    'round_label' => $roundLabel, 'record_id' => $review->butir?->record?->id,
                                    'status' => $review->status, 'hasil_review' => $review->hasil_review ?? '', 'deliverables' => $review->deliverables ?? '',
                                    'tahap_review' => $review->tahap_review,
                                    'nomor_surat_direksi' => $nomorSuratDireksi ?? '',
                                    'nomor_surat_direksi_dari_kompilasi' => $nomorDariKompilasi !== null,
                                    ...($isInitialSnp ? [
                                        'nomor_surat_reviu' => $review->nomor_surat_reviu ?? '',
                                        'tanggal_surat_reviu' => $review->tanggal_surat_reviu?->toDateString() ?? '',
                                        'perihal_surat' => $review->perihal_surat ?? '',
                                    ] : []),
                                    'tanggal_reviu' => $module === 'snp' ? $review->tanggal_reviu?->toDateString() : null,
                                    'compilation' => $materials['compilation']['content'] ?? '', 'compilation_deliverables' => $materials['compilation']['deliverables'] ?? '',
                                    'ubah_tgl' => $compilation?->ubah_tgl?->format('d/m/Y'),
                                    'status_pengajuan_tgl' => $compilation?->status_pengajuan_tgl ?? 'pending',
                                    'can_decide_date' => $compilation?->ubah_tgl && $compilation->status_pengajuan_tgl === 'pending' && $review->tahap_review === 'tindak_lanjut',
                                    'date_proposal_reason' => $compilation?->alasan_pengajuan_tgl ?? '',
                                    'jatuh_tempo_tl' => app(\App\Services\SuratTanggalService::class)->suggestedDate(),
                                    'suggested_date' => app(\App\Services\SuratTanggalService::class)->suggestedDate(),
                                    'alasan_jatuh_tempo' => '', 'alasan_keputusan_tgl' => '',
                                    'image_upload_url' => route($module.'.reviu.images.store', $review, false),
                                ];
                                if ($canCorrect) {
                                    $correctionPayload = array_replace($payload, [
                                        'action' => route('snp.reviu.correct', $review),
                                        'is_correction' => true,
                                        'versi_reviu' => $correction->version($review),
                                        'status_awal' => $review->status,
                                        'status_label_awal' => \App\Enums\ReviuStatus::labelFor($review->status),
                                        'can_change_status' => $correction->canChangeStatus($review),
                                        'show_review_date' => \App\Services\SnpButirWorkflow::terminal($review->status),
                                        'has_review_date' => $review->tanggal_reviu !== null,
                                        'has_review_result' => filled($review->hasil_review),
                                        'attachments' => [
                                            'dokumen' => $review->dokumen ? route('snp.reviu.hasil-dokumen', $review) : null,
                                            'dokumen_memo' => $review->dokumen_memo ? route('snp.reviu.dokumen-memo', $review) : null,
                                        ],
                                        'remove_attachment' => ['dokumen' => false, 'dokumen_memo' => false],
                                    ]);
                                }
                            @endphp
                            <tr @if ($grouped)
                                data-snp-butir-search="{{ $review->id_butir_snp.' '.app(\App\Services\SnpButirContent::class)->plain($butirContent) }}"
                                x-show="matchesButir($el)"
                            @endif>
                                <td class="px-6 py-5 align-top">
                                    @if ($grouped)
                                        <p class="snp-workflow-item-id">{{ $review->id_butir_snp }}</p>
                                        <span class="snp-workflow-badge snp-workflow-mobile-status" data-status="{{ $review->status }}">{{ $reviewLabel }}</span>
                                        <p class="mt-2 text-xs text-slate-600">{{ $roundLabel }}</p>
                                    @else
                                        <p class="font-bold text-blue-700">{{ $materials['letter_number'] ?? $review->butir?->record?->nomor_surat }}</p>
                                        <p class="mt-2 text-xs text-slate-600">{{ $review->{'id_butir_'.$module} }} · {{ $roundLabel }}</p>
                                    @endif
                                    @if ($perButir ? (int) $review->tahap_id !== (int) $review->butir?->tahap_aktif_id : $review->putaran?->archived_at)
                                        <p class="mt-2 text-xs font-semibold text-slate-500">{{ $canCorrect ? 'Putaran sebelumnya' : 'Putaran lama (terkunci)' }}</p>
                                    @endif
                                    @unless ($grouped)
                                        <p class="mt-2 text-xs text-slate-600">Status Surat: {{ \App\Enums\SuratStatus::labelFor($review->butir?->record?->status) }}</p>
                                    @endunless
                                    @if ($perButir && $review->butir?->closed_review_id)
                                        <p class="mt-2 text-xs font-semibold text-blue-700">Butir ditutup · {{ app(\App\Services\SnpButirWorkflow::class)->closedLabel($review->butir) }}</p>
                                    @elseif (!$perButir && $review->butir?->record?->closed_at)
                                        <p class="mt-2 text-xs font-semibold text-blue-700">Close · {{ $review->butir->record->closed_at->format('d/m/Y H:i') }}. Bahan dan keputusan reviu terkunci.</p>
                                    @endif
                                    @if ($module === 'snp' && $review->tanggal_reviu)
                                        <p class="mt-2 text-xs text-slate-600">Tanggal Reviu: {{ $review->tanggal_reviu->format('d/m/Y') }}</p>
                                    @endif
                                    <p class="mt-2 text-xs text-slate-600">Komite: {{ $review->komite?->nama_komite ?? 'Belum ditetapkan' }}</p>
                                    <x-butir-preview class="mt-3" :content="$butirContent" :butir-id="$review->{'id_butir_'.$module}" />
                                    @if ($revised)
                                        <x-surat-tenggat :record="$review->butir->record" :stage="$review->tahapProses" :butir="$review->butir" :show-label="!$grouped || $review->tahapProses === null" />
                                    @endif
                                </td>
                                <td class="px-6 py-5 align-top text-sm">
                                    @if ($grouped)<span class="snp-workflow-mobile-label" aria-hidden="true">Bahan Reviu</span>@endif
                                    @if ($compilation)
                                        <p class="font-semibold text-slate-600">Hasil Kompilasi</p>
                                        @if ($revised)<p class="mt-2 text-xs text-blue-700">Salinan bahan saat kompilasi</p>@endif
                                        <x-snp-workflow-preview :enabled="$grouped" :expandable="!$canReview && !$canCorrect" label="bahan reviu">
                                            <x-rich-content :content="$materials['compilation']['content']" :preview-images="$grouped" :class="!$grouped ? 'mt-3' : ''" />
                                            <p @class(['whitespace-pre-line', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>Deliverables: {{ $materials['compilation']['deliverables'] ?? '-' }}</p>
                                        </x-snp-workflow-preview>
                                        @if ($compilation->ubah_tgl)
                                            <p class="mt-3 text-xs text-slate-600">Pengajuan jatuh tempo: {{ $compilation->ubah_tgl->format('d/m/Y') }} · {{ $compilation->status_pengajuan_tgl }}</p>
                                        @endif
                                        @if (($revised ? data_get($compilation->salinan_konteks, 'kompilasi.dokumen.path') : $compilation->dokumen) && auth()->user()->{'canReview'.ucfirst($module).'ByKomite'}($review->komite_id))
                                            <a href="{{ route($module.'.reviu.dokumen', $review) }}" class="mt-3 inline-block text-blue-700 underline">Dokumen Kompilasi</a>
                                        @endif
                                    @elseif ($revised)
                                        <p class="font-semibold text-amber-700">Salinan bahan perlu rekonsiliasi</p>
                                        <p class="mt-2 text-xs text-slate-500">Riwayat tetap tersimpan. Reviu dinonaktifkan sampai hubungan tahap dan kompilasi dapat diverifikasi.</p>
                                    @else
                                        <p class="font-semibold text-slate-500">Riwayat alur lama · {{ $review->tahap_review === 'tindak_lanjut' ? 'Tindak Lanjut' : 'Tanggapan' }}</p>
                                        <x-snp-workflow-preview :enabled="$grouped" label="bahan reviu lama">
                                            <p @class(['whitespace-pre-line', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>{{ $review->tahap_review === 'tindak_lanjut' ? $review->tindakLanjut?->tindak_lanjut : $review->tanggapan?->tanggapan }}</p>
                                            <p @class(['whitespace-pre-line', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>Deliverables: {{ $legacySource?->deliverables ?? '-' }}</p>
                                        </x-snp-workflow-preview>
                                        @if ($legacySource?->dokumen && auth()->user()->{'canReview'.ucfirst($module).'ByKomite'}($review->komite_id))
                                            <a href="{{ route($module.'.reviu.dokumen', $review) }}" class="mt-3 inline-block text-blue-700 underline">Dokumen Bahan Reviu Lama</a>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-6 py-5 align-top text-sm">
                                    @if ($grouped)<span class="snp-workflow-mobile-label" aria-hidden="true">Hasil Reviu</span>@endif
                                    <p @class(['snp-workflow-badge snp-workflow-desktop-status' => $grouped, 'font-semibold text-blue-700' => ! $grouped])
                                        @if ($grouped) data-status="{{ $review->status }}" @endif>{{ $reviewLabel }}</p>
                                    @if (filled($nomorSuratDireksi))
                                        <p class="mt-2 text-xs text-slate-600">{{ $isInitialSnp ? 'Nomor Surat dari Direksi yang Akan Direviu' : 'Nomor Surat dari Direksi' }} {{ $nomorSuratDireksi }}</p>
                                    @endif
                                    @if ($isInitialSnp)
                                        @include('layouts.snp.partials.letter-details', ['details' => [
                                            'Nomor Surat Reviu' => $review->nomor_surat_reviu,
                                            'Tanggal Surat Reviu' => $review->tanggal_surat_reviu?->format('d/m/Y'),
                                            'Perihal Surat' => $review->perihal_surat,
                                        ]])
                                    @endif
                                    @if ($revised && (!$perButir || $review->status === \App\Enums\ReviuStatus::TindakLanjutBelumSesuai->value))
                                        @php($penetapan = $review->riwayatTanggal->where('jenis', 'penetapan_tindak_lanjut'))
                                        @foreach ($perButir ? $penetapan->take(-1) : $penetapan as $tanggal)
                                            <p class="mt-2 text-xs text-slate-600">Jatuh Tempo Tindak Lanjut Putaran Berikutnya: {{ $tanggal->tanggal_baru->format('d/m/Y') }} 23.59 WIB. {{ $tanggal->alasan }}</p>
                                        @endforeach
                                    @endif
                                    @if (! $grouped || $review->hasil_review || $review->deliverables)
                                        <x-snp-workflow-preview :enabled="$grouped" :expandable="!$canReview && !$canCorrect" label="hasil reviu">
                                            <x-rich-content :content="$review->hasil_review" :preview-images="$grouped" :class="!$grouped ? 'mt-3' : ''" />
                                            <p @class(['whitespace-pre-line', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>Deliverables: {{ $review->deliverables ?? '-' }}</p>
                                        </x-snp-workflow-preview>
                                    @else
                                        <p class="mt-2 text-slate-500">Belum ada hasil reviu.</p>
                                    @endif
                                    @if (! $grouped || $review->updater || $review->creator || $review->updated_at)
                                        <p @class(['text-xs text-slate-500', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>Disimpan oleh: {{ $review->updater?->name ?? $review->creator?->name ?? '-' }} · {{ $review->updated_at?->format('d/m/Y H:i') ?? '-' }}</p>
                                    @endif
                                    @if ($review->dokumen && auth()->user()->{'canReview'.ucfirst($module).'ByKomite'}($review->komite_id))
                                        <a href="{{ route($module.'.reviu.hasil-dokumen', $review) }}" class="mt-3 inline-block text-blue-700 underline">Dokumen Hasil Reviu</a>
                                    @endif
                                    @if ($module === 'snp' && $review->dokumen_memo && auth()->user()->canReviewSnpByKomite($review->komite_id))
                                        <a href="{{ route('snp.reviu.dokumen-memo', $review) }}" class="mt-3 inline-block text-blue-700 underline">Memo Reviu (Komite Kepada Ketua Dewas)</a>
                                    @endif
                                </td>
                                <td class="px-6 py-5 align-top">
                                    @if ($canReview)
                                        <button type="button" data-reviu-putaran @click="openMaterialModal(@js($payload))"
                                            @class(['snp-workflow-button snp-workflow-button--primary' => $grouped, 'rounded-xl bg-amber-500 px-4 py-2 text-sm font-bold text-white' => ! $grouped])>Detail / Reviu</button>
                                    @elseif ($canCorrect)
                                        <button type="button" data-edit-reviu @click="openMaterialModal(@js($correctionPayload))" class="snp-workflow-button snp-workflow-button--primary">Edit Reviu</button>
                                    @else
                                        <span class="text-xs text-slate-500">Hanya dapat dibaca</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-10 text-center text-slate-500">Belum ada kompilasi yang dikirim ke reviu.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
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
                            x-text="selected.is_correction ? 'Edit Reviu' : @js(\App\Services\IsianUnitTahapService::enabled($module) ? 'Reviu Tanggapan & Tindak Lanjut' : 'Reviu Tanggapan')">Reviu</h2>
                        <p data-workflow-context class="mt-1 text-sm text-slate-500" x-text="selected.butir_id + ' · ' + selected.round_label"></p>
                    </div>
                    <button type="button" @click="openModal = false" aria-label="Tutup modal" @if ($grouped) data-snp-modal-close @endif
                        @class(['snp-workflow-button' => $grouped, 'text-2xl text-slate-500' => ! $grouped])>&times;</button>
                </div>
                @if ($grouped)<div class="snp-workflow-dialog__body">@endif
                @include('layouts.partials.reviu-bahan-preview', ['showCompilation' => true])
                <form method="POST" :action="selected.action" enctype="multipart/form-data" data-reviu-form @if ($grouped) id="snp-workflow-reviu-form" @endif>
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
                            @include('layouts.snp.partials.review-letter-fields', ['state' => 'selected'])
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
                    <template x-if="!selected.is_correction && selected.ubah_tgl{{ \App\Services\IsianUnitTahapService::enabled($module) ? ' && selected.can_decide_date' : '' }}">
                        <div class="mt-5">
                            <label class="mb-2 block text-sm font-semibold" x-text="'Pengajuan Jatuh Tempo: ' + selected.ubah_tgl"></label>
                            <select name="status_pengajuan_tgl" x-model="selected.status_pengajuan_tgl" class="w-full rounded-xl border-slate-300">
                                <option value="pending">Pending</option><option value="disetujui">Disetujui</option><option value="ditolak">Ditolak</option>
                            </select>
                            @if (\App\Services\IsianUnitTahapService::enabled($module))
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
                        <template x-if="(@js(\App\Models\SnpReview::CLOSING_STATUSES)).includes(selected.status) || (selected.is_correction && !selected.can_change_status && selected.show_review_date)">
                            <div class="mt-5">
                                <label for="tanggal-reviu" class="mb-2 block text-sm font-semibold">Tanggal Reviu</label>
                                <input id="tanggal-reviu" name="tanggal_reviu" type="date" x-model="selected.tanggal_reviu"
                                    :required="!selected.is_correction || selected.status !== selected.status_awal || selected.has_review_date"
                                    class="w-full rounded-xl border-slate-300">
                            </div>
                        </template>
                    @endif
                    @if (\App\Services\IsianUnitTahapService::enabled($module))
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
