<div class="space-y-4">
    <div>
        <label for="nomor-surat-direksi" class="mb-2 block text-sm font-semibold text-slate-700"
            @unless ($allStages ?? false)
                x-text="{{ $state }}.tahap_review === 'tindak_lanjut' ? 'Nomor Surat dari Direksi' : 'Nomor Surat dari Direksi yang Akan Direviu'"
            @endunless>Nomor Surat dari Direksi yang Akan Direviu</label>
        <input id="nomor-surat-direksi" type="text" name="nomor_surat_direksi" maxlength="255" required
            x-model="{{ $state }}.nomor_surat_direksi" :readonly="{{ $state }}.nomor_surat_direksi_dari_kompilasi"
            :class="{ 'bg-slate-100': {{ $state }}.nomor_surat_direksi_dari_kompilasi }"
            class="w-full rounded-xl border-slate-300">
        <p x-show="{{ $state }}.nomor_surat_direksi_dari_kompilasi" class="mt-1 text-xs text-slate-500">Diisi dari Kompilasi.</p>
    </div>
    @unless ($allStages ?? false)
        <template x-if="{{ $state }}.tahap_review === 'tanggapan'">
    @endunless
    @include('layouts.snp.partials.letter-fields', [
        'state' => $state,
        'numberField' => 'nomor_surat_reviu', 'numberLabel' => 'Nomor Surat Reviu',
        'dateField' => 'tanggal_surat_reviu', 'dateLabel' => 'Tanggal Surat Reviu',
    ])
    @unless ($allStages ?? false)
        </template>
    @endunless
</div>
