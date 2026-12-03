<details class="archive-detail archive-divider" :id="'arsip-' + butir.key" x-data="{ mounted: false }" @toggle.self="mounted = mounted || $el.open">
    <summary>
        <span class="archive-item-number" x-text="index + 1"></span>
        <span class="archive-detail-title" x-text="butirCaption(butir)"></span>
        <span class="archive-badge" :class="isClosed(butir) ? 'archive-complete' : 'archive-tag'"
            x-text="isClosed(butir) ? 'Ditutup' : 'Dalam proses'"></span>
        @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'archive-chevron h-4 w-4'])
    </summary>
    <template x-if="mounted">
        <div class="archive-detail-body archive-stack">
            @include('layouts.snp.arsip.editor', ['label' => 'Isi Butir SNP', 'editorKey' => 'butir.key', 'modelExpression' => 'butir.butir_snp'])
            <div class="archive-grid">
                <label class="archive-field">
                    <span class="archive-field-label">Direktorat Penanggung Jawab</span>
                    <select class="archive-input" x-model="butir.direktorat_id" @change="changeDirectorate(butir, $event.target.value)">
                        <option value="">Pilih Direktorat</option>
                        <template x-for="option in catalogue.direktorat" :key="option.id">
                            <option :value="option.id" x-text="label(option, 'nama_direktorat')"></option>
                        </template>
                    </select>
                </label>
                <label class="archive-field">
                    <span class="archive-field-label">PIC Utama</span>
                    <select class="archive-input" x-model="butir.unit_kerja_utama_id">
                        <option value="">Pilih PIC Utama</option>
                        <template x-for="option in primaryUnits(butir)" :key="option.id">
                            <option :value="option.id" x-text="label(option, 'nama_unit')"></option>
                        </template>
                    </select>
                </label>
                <div class="archive-field">
                    <span class="archive-field-label">PIC Pendukung</span>
                    <template x-for="(unit, picIndex) in butir.unit_kerja_pendukung_id" :key="picIndex">
                        <div class="archive-inline-actions">
                            <select class="archive-input" aria-label="PIC Pendukung" x-model="butir.unit_kerja_pendukung_id[picIndex]">
                                <option value="">Pilih PIC Pendukung</option>
                                <template x-for="option in catalogue.unit" :key="option.id">
                                    <option :value="option.id" x-text="label(option, 'nama_unit')"></option>
                                </template>
                            </select>
                            <button type="button" class="archive-link archive-remove text-xs"
                                @click="butir.unit_kerja_pendukung_id.splice(picIndex, 1)">Hapus PIC</button>
                        </div>
                    </template>
                    <button type="button" class="archive-link justify-self-start" @click="(butir.unit_kerja_pendukung_id ??= []).push('')">+ Tambah PIC pendukung</button>
                </div>
                <label class="archive-field">
                    <span class="archive-field-label">Komite Dewas</span>
                    <select class="archive-input" x-model="butir.komite_id">
                        <option value="">Pilih Komite Dewas</option>
                        <template x-for="option in catalogue.komite" :key="option.id">
                            <option :value="option.id" x-text="option.nama_komite"></option>
                        </template>
                    </select>
                </label>
                <label class="archive-field">
                    <span class="archive-field-label">Tanggal Terbit Butir</span>
                    <input type="date" class="archive-input" x-model="butir.tanggal_terbit">
                </label>
            </div>
            <div class="archive-entries">
                <header class="archive-section-heading">
                    <h3 class="archive-field-label">Riwayat butir</h3>
                    <button type="button" class="archive-btn archive-btn-soft" @click="addRound(butir)">+ Tambah putaran</button>
                </header>
                <template x-for="round in roundsFor(butir)" :key="roundKey(round)">
                    @include('layouts.snp.arsip.putaran')
                </template>
            </div>
            <button type="button" class="archive-link archive-remove justify-self-start text-xs" @click="removeButir(butir)">Hapus butir</button>
        </div>
    </template>
</details>
