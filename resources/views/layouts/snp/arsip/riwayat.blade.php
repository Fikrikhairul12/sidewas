<div class="archive-stack">
    <div class="archive-footer !mb-0">
        <h3 x-text="isInitial(round) ? 'Tanggapan Awal' : 'Tindak Lanjut'"></h3>
        <button type="button" class="archive-btn archive-btn-soft" @click="addResponse(history)"
            x-text="isInitial(round) ? '+ Tambah tanggapan' : '+ Tambah tindak lanjut'"></button>
    </div>
    <template x-for="(response, responseIndex) in history.isian" :key="response.key">
        <div class="archive-response archive-stack">
            <div class="archive-grid">
                <label class="archive-field">
                    <span class="archive-field-label">Unit Pengisi</span>
                    <select class="archive-input" x-model="response.unit_kerja_id">
                        <option value="">Pilih Unit Pengisi</option>
                        <template x-for="option in catalogue.unit" :key="option.id">
                            <option :value="option.id" x-text="label(option, 'nama_unit')"></option>
                        </template>
                    </select>
                </label>
                <label class="archive-field">
                    <span class="archive-field-label" x-text="isInitial(round) ? 'Tanggal Tanggapan' : 'Tanggal Tindak Lanjut'"></span>
                    <input type="date" class="archive-input" x-model="response.tanggal">
                </label>
            </div>
            <template x-if="isInitial(round)">
                @include('layouts.snp.arsip.editor', ['label' => 'Tanggapan Awal', 'editorKey' => 'response.key', 'modelExpression' => 'response.isi'])
            </template>
            <template x-if="!isInitial(round)">
                @include('layouts.snp.arsip.editor', ['label' => 'Isi Tindak Lanjut', 'editorKey' => 'response.key', 'modelExpression' => 'response.isi'])
            </template>
            <label class="archive-field">
                <span class="archive-field-label">Deliverables</span>
                <textarea class="archive-input" rows="2" x-model="response.deliverables"></textarea>
            </label>
            @include('layouts.snp.arsip.berkas', ['slotExpression' => "slot(round, butir, 'isian', response)", 'labelExpression' => "isInitial(round) ? 'Dokumen Pendukung' : 'Dokumen'"])
            <button type="button" class="archive-link archive-remove justify-self-start text-xs" @click="history.isian.splice(responseIndex, 1)">Hapus isian unit</button>
        </div>
    </template>
</div>

<div class="archive-stage-block archive-stack">
    <h3>Kompilasi</h3>
    @include('layouts.snp.arsip.editor', ['label' => 'Hasil Kompilasi', 'editorKey' => "slot(round, butir, 'kompilasi')", 'modelExpression' => 'history.kompilasi.hasil_kompilasi'])
    <div class="archive-grid">
        <label class="archive-field">
            <span class="archive-field-label">Deliverables Kompilasi</span>
            <textarea class="archive-input" rows="2" x-model="history.kompilasi.deliverables"></textarea>
        </label>
        <label class="archive-field">
            <span class="archive-field-label">Tanggal Kompilasi</span>
            <input type="date" class="archive-input" x-model="history.kompilasi.tanggal">
        </label>
    </div>
    @include('layouts.snp.arsip.berkas', ['slotExpression' => "slot(round, butir, 'kompilasi')", 'label' => 'Dokumen Kompilasi'])
</div>

<div class="archive-stage-block archive-stack">
    <h3>Reviu</h3>
    @include('layouts.snp.arsip.editor', ['label' => 'Hasil Reviu', 'editorKey' => "slot(round, butir, 'reviu')", 'modelExpression' => 'history.reviu.hasil_review'])
    <label class="archive-field">
        <span class="archive-field-label">Deliverables Reviu</span>
        <textarea class="archive-input" rows="2" x-model="history.reviu.deliverables"></textarea>
    </label>
    <div class="archive-grid">
        <label class="archive-field">
            <span class="archive-field-label">Status Reviu</span>
            <select class="archive-input" x-model="history.reviu.status">
                <option value="">Belum tercatat</option>
                @foreach ($decisions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="archive-field">
            <span class="archive-field-label">Tanggal Reviu</span>
            <input type="date" class="archive-input" x-model="history.reviu.tanggal_reviu">
        </label>
    </div>
    <div class="archive-grid">
        @include('layouts.snp.arsip.berkas', ['slotExpression' => "slot(round, butir, 'reviu')", 'label' => 'Dokumen Reviu'])
        @include('layouts.snp.arsip.berkas', ['slotExpression' => "slot(round, butir, 'memo-reviu')", 'label' => 'Memo Reviu'])
    </div>
</div>
