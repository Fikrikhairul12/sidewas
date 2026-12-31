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
                    $materials = $previewBahan[$review->id] ?? $materialPreview->forReview($review, auth()->user());
                    $nomorDariKompilasi = $module === 'snp' ? $review->nomorSuratDireksiDariKompilasi() : null;
                    $nomorSuratDireksi = $nomorDariKompilasi ?? ($perButir
                        ? app(\App\Services\SnpButirWorkflow::class)->reviewLetterNumber($review)
                        : ($module === 'snp' ? $review->nomor_surat_direksi : null));
                    $correction = $perButir ? app(\App\Services\SnpReviewCorrection::class) : null;
                    $canCorrect = $correction?->canCorrect(auth()->user(), $review) ?? false;
                    $canReview = $workflow->canReview(auth()->user(), $review);
                    $reviewLabel = \App\Enums\ReviuStatus::labelFor($review->status);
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
                        ...($grouped ? [
                            'nomor_surat_reviu' => $review->nomor_surat_reviu ?? '',
                            'tanggal_surat_reviu' => ($review->tanggal_surat_reviu ?? $review->tanggal_reviu)?->toDateString() ?? '',
                            'perihal_surat' => $review->perihal_surat ?? '',
                        ] : []),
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
                            'has_review_date' => $payload['tanggal_surat_reviu'] !== '',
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
                        @if ($grouped && $review->tanggal_reviu && ! $review->tanggal_surat_reviu)
                            <p class="mt-2 text-xs text-slate-600">Tanggal Reviu: {{ $review->tanggal_reviu->format('d/m/Y') }}</p>
                        @endif
                        <p class="mt-2 text-xs text-slate-600">Komite: {{ $review->komite?->nama_komite ?? 'Belum ditetapkan' }}</p>
                        <x-butir-preview class="mt-3" :content="$butirContent" :butir-id="$review->{'id_butir_'.$module}" />
                        @if ($revision)
                            <x-surat-tenggat :record="$review->butir->record" :stage="$review->tahapProses" :butir="$review->butir" :show-label="!$grouped || $review->tahapProses === null" />
                        @endif
                    </td>
                    <td class="px-6 py-5 align-top text-sm">
                        @if ($grouped)<span class="snp-workflow-mobile-label" aria-hidden="true">Bahan Reviu</span>@endif
                        @if ($compilation)
                            <p class="font-semibold text-slate-600">Hasil Kompilasi</p>
                            @if ($revision)<p class="mt-2 text-xs text-blue-700">Salinan bahan saat kompilasi</p>@endif
                            <x-snp-workflow-preview :enabled="$grouped" :expandable="!$canReview && !$canCorrect" label="bahan reviu">
                                <x-rich-content :content="$materials['compilation']['content']" :preview-images="$grouped" :class="!$grouped ? 'mt-3' : ''" />
                                <p @class(['whitespace-pre-line', 'mt-2' => $grouped, 'mt-3' => ! $grouped])>Deliverables: {{ $materials['compilation']['deliverables'] ?? '-' }}</p>
                            </x-snp-workflow-preview>
                            @if ($compilation->ubah_tgl)
                                <p class="mt-3 text-xs text-slate-600">Pengajuan jatuh tempo: {{ $compilation->ubah_tgl->format('d/m/Y') }} · {{ $compilation->status_pengajuan_tgl }}</p>
                            @endif
                            @if (($revision ? data_get($compilation->salinan_konteks, 'kompilasi.dokumen.path') : $compilation->dokumen) && auth()->user()->{'canReview'.ucfirst($module).'ByKomite'}($review->komite_id))
                                <a href="{{ route($module.'.reviu.dokumen', $review) }}" class="mt-3 inline-block text-blue-700 underline">Dokumen Kompilasi</a>
                            @endif
                        @elseif ($revision)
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
                            <p class="mt-2 text-xs text-slate-600">Nomor Surat dari Direksi yang Akan Direviu {{ $nomorSuratDireksi }}</p>
                        @endif
                        @if ($grouped)
                            @include('layouts.snp.partials.letter-details', ['details' => [
                                'Nomor Surat Reviu' => $review->nomor_surat_reviu,
                                'Tanggal Surat Reviu' => $review->tanggal_surat_reviu?->format('d/m/Y'),
                                'Perihal Surat' => $review->perihal_surat,
                            ]])
                        @endif
                        @if ($revision && (!$perButir || $review->status === \App\Enums\ReviuStatus::TindakLanjutBelumSesuai->value))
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
