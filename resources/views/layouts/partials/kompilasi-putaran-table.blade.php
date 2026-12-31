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
                    $compilation = ($compilations ?? null)?->get($butir->id) ?? $compilationFor($butir);
                    $unitIds = $butir->butirPics->whereIn('jenis_pic', ['utama', 'pendukung'])->pluck('unit_kerja_id')->filter()->unique();
                    $responses = $revision ? $snapshotWorkflow->sources($butir) : $workflow->current($butir->tanggapanAktif, $butir);
                    $answered = $responses->pluck('unit_kerja_id')->filter()->unique();
                    $canCompile = $workflow->canCompile(auth()->user(), $butir);
                    $compilationStatus = $compilation?->status ?? 'belum_dikompilasi';
                    $compilationLabel = $statusOptions[$compilationStatus] ?? $compilation?->status;
                    $foldUnits = $grouped && $responses->count() > 2;
                    $payload = $canCompile ? [
                        'preview' => $previewBahan[$butir->id] ?? $materialPreview->forCompilation($butir, auth()->user()),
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
                    ] : [];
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
