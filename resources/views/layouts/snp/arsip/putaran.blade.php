<details class="archive-detail archive-divider" :id="'arsip-' + round.key" x-data="{ mounted: false }" @toggle.self="mounted = mounted || $el.open">
    <summary>
        <span class="archive-detail-title">
            <span x-text="roundTitle(round)"></span>
            <span class="archive-muted" x-text="form.butir.length ? roundCount(round) + ' dari ' + form.butir.length + ' butir tercatat' : 'Belum ada butir'"></span>
        </span>
        @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'archive-chevron h-4 w-4'])
    </summary>
    <template x-if="mounted">
        <div class="archive-detail-body archive-stack">
            <div class="archive-grid" :class="{ 'archive-grid-three': !isInitial(round) }">
                <template x-if="!isInitial(round)">
                    <label class="archive-field">
                        <span class="archive-field-label">Nomor Putaran</span>
                        <input type="number" min="1" class="archive-input" x-model.number="round.nomor_putaran">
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
            <div class="archive-entries" x-show="form.butir.length">
                <template x-for="(butir, index) in form.butir" :key="butir.key">
                    <details class="archive-detail" :class="{ 'archive-divider': index > 0 }"
                        x-data="{ ready: false }" @toggle.self="ready = ready || $el.open">
                        <summary>
                            <span class="archive-detail-title">
                                <span x-text="'Butir ' + (index + 1)"></span>
                                <span class="archive-muted" x-text="butirCaption(butir)"></span>
                            </span>
                            <span class="archive-muted" x-text="hasHistory(round, butir) ? 'Ada riwayat' : 'Belum tercatat'"></span>
                            @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'archive-chevron h-4 w-4'])
                        </summary>
                        <template x-if="ready">
                            <div class="archive-detail-body archive-stack" x-data="{ history: round.riwayat[butir.key] }">
                                @include('layouts.snp.arsip.riwayat')
                            </div>
                        </template>
                    </details>
                </template>
            </div>
            <p class="archive-muted" x-show="!form.butir.length">Tambahkan butir untuk mengisi riwayat.</p>
            <button type="button" x-show="!isInitial(round)" class="archive-link archive-remove justify-self-start text-xs" @click="removeRound(round)">Hapus putaran</button>
        </div>
    </template>
</details>
