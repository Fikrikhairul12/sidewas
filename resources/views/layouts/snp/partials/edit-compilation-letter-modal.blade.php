<div x-data="{ openModal: false, letter: {}, submitting: false }"
    @snp-edit-compilation-letter.window="letter = $event.detail; submitting = false; openModal = true"
    @keydown.escape.window="openModal = false" @pageshow.window="submitting = false"
    x-show="openModal" x-transition.opacity.duration.180ms style="display: none;"
    data-snp-workflow-modal="edit-compilation-letter" x-snp-workflow-modal="openModal"
    class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8">
    <div class="snp-workflow-dialog snp-kompilasi__dialog" role="dialog" aria-modal="true" aria-labelledby="edit-compilation-letter-title">
        <div class="snp-workflow-dialog__header">
            <div>
                <h2 id="edit-compilation-letter-title" class="text-xl font-bold text-slate-800">Edit Data Surat Direksi</h2>
                <p class="mt-1 text-sm text-slate-500" x-text="letter.butir_id"></p>
            </div>
            <button type="button" class="snp-workflow-button" data-snp-modal-close
                @click="openModal = false" aria-label="Tutup modal">&times;</button>
        </div>
        <div class="snp-workflow-dialog__body">
            <form id="edit-compilation-letter-form" method="POST" :action="letter.action" :aria-busy="submitting"
                @submit="submitting = true; $dispatch('snp-surat-submitting')">
                @csrf
                @method('PATCH')
                <input type="hidden" name="versi_surat" :value="letter.versi_surat">
                @include('layouts.snp.partials.letter-fields', [
                    'state' => 'letter',
                    'numberField' => 'nomor_surat_direksi', 'numberLabel' => 'Nomor Surat Dari Direksi',
                    'dateField' => 'tanggal_surat', 'dateLabel' => 'Tanggal Surat',
                ])
            </form>
        </div>
        <x-snp-workflow-form-actions form="edit-compilation-letter-form" submit="Simpan Data Surat"
            submit-expression="submitting ? 'Menyimpan…' : 'Simpan Data Surat'" busy-expression="submitting" />
    </div>
</div>
