<details class="archive-detail archive-divider" :id="'arsip-' + roundKey(round)" x-data="{ mounted: false }" @toggle.self="mounted = mounted || $el.open">
    <summary>
        <span class="archive-detail-title">
            <span x-text="roundTitle(round)"></span>
            <span class="archive-muted" x-text="hasHistory(round, butir) || round.mulai || round.batas ? 'Ada riwayat' : 'Belum tercatat'"></span>
        </span>
        @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'archive-chevron h-4 w-4'])
    </summary>
    <template x-if="mounted">
        <div class="archive-detail-body archive-stack">
            <div class="archive-grid" :class="{ 'archive-grid-three': !isInitial(round) }">
                <template x-if="!isInitial(round)">
                    <label class="archive-field">
                        <span class="archive-field-label">Nomor Putaran</span>
                        <input type="number" min="1" class="archive-input" :value="round.nomor_putaran"
                            @input="round.nomor_putaran = $event.target.valueAsNumber > 0 ? $event.target.valueAsNumber : null">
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
            <button type="button" x-show="!isInitial(round)" class="archive-link archive-remove justify-self-start text-xs" @click="removeRound(round)">Hapus putaran</button>
        </div>
    </template>
</details>
