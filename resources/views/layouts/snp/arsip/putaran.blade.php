<div class="archive-stack">
    <div class="archive-grid" :class="{ 'archive-grid-three': !isInitial(round) }">
        <template x-if="!isInitial(round)">
            <label class="archive-field">
                <span class="archive-field-label">Nomor Surat dari Direksi <span class="archive-muted">(opsional)</span></span>
                <input type="text" maxlength="255" class="archive-input" x-model="round.nomor_surat_direksi">
            </label>
        </template>
        <label class="archive-field">
            <span class="archive-field-label">Tanggal Mulai</span>
            <input type="date" class="archive-input" x-model="round.mulai">
        </label>
        <label class="archive-field">
            <span class="archive-field-label">Batas Waktu</span>
            <input type="date" class="archive-input" x-model="round.batas">
        </label>
    </div>
    <div class="archive-stack" x-data="{ history: round.riwayat[butir.key] }">
        @include('layouts.snp.arsip.riwayat')
    </div>
    <button type="button" x-show="!isInitial(round)" class="archive-link archive-remove justify-self-start text-xs" @click="removeRound(round)">Hapus Putaran</button>
</div>
