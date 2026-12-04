<div class="archive-stage-block archive-stack" x-data="{ tab: 'isian', response: history.isian[0] }">
    <div class="archive-tabs" role="group" aria-label="Bagian riwayat">
        <button type="button" class="archive-btn" :aria-pressed="tab === 'isian'" @click="tab = 'isian'"
            x-text="isInitial(round) ? 'Tanggapan Awal' : 'Tindak Lanjut'"></button>
        <button type="button" class="archive-btn" :aria-pressed="tab === 'reviu'" @click="tab = 'reviu'">Reviu</button>
    </div>

    <div class="archive-stack" x-show="tab === 'isian'">
        <div class="archive-grid">
            <label class="archive-field">
                <span class="archive-field-label">Nomor Surat dari Direksi <span class="archive-muted">(opsional)</span></span>
                <input type="text" maxlength="255" class="archive-input" x-model="response.nomor_surat_direksi">
            </label>
            <label class="archive-field">
                <span class="archive-field-label">Tanggal Surat dari Direksi <span class="archive-muted">(opsional)</span></span>
                <input type="date" class="archive-input" x-model="response.tanggal_surat_direksi">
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
    </div>

    <div class="archive-stack" x-show="tab === 'reviu'" style="display: none">
        <div class="archive-grid">
            <label class="archive-field">
                <span class="archive-field-label">Nomor Surat dari Dewas <span class="archive-muted">(opsional)</span></span>
                <input type="text" maxlength="255" class="archive-input" x-model="history.reviu.nomor_surat_dewas">
            </label>
            <label class="archive-field">
                <span class="archive-field-label">Tanggal Surat dari Dewas <span class="archive-muted">(opsional)</span></span>
                <input type="date" class="archive-input" x-model="history.reviu.tanggal_surat_dewas">
            </label>
        </div>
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
        </div>
        <div class="archive-grid">
            @include('layouts.snp.arsip.berkas', ['slotExpression' => "slot(round, butir, 'reviu')", 'label' => 'Dokumen Reviu'])
            @include('layouts.snp.arsip.berkas', ['slotExpression' => "slot(round, butir, 'memo-reviu')", 'label' => 'Memo Reviu'])
        </div>
    </div>

    <template x-if="round.nomor_surat_direksi?.trim() || response.tanggal || history.isian.length > 1 || hasArchivedCompilation(round, butir)">
        @include('layouts.snp.arsip.riwayat-lama')
    </template>
</div>
