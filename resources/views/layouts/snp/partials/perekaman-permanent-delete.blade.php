@php
    $confirmation = \App\Services\SnpPermanentDeletion::confirmationFor($record);
    $dialogId = 'perekaman-hapus-' . $record->id;
    $confirmationLabel = filled(trim($record->nomor_surat ?? '')) ? 'Nomor surat' : 'ID SNP';
@endphp

<div class="snp-perekaman-card__permanent-delete" x-data="{ confirmation: '', reason: '', deleting: false }">
    <button type="button" class="snp-workflow-button snp-perekaman-card__delete" data-perekaman-permanent-delete
        @click="confirmation = ''; reason = ''; $refs.deleteDialog.showModal()">
        @include('layouts.sidebar-icon', ['icon' => 'trash'])
        Hapus Permanen
    </button>

    <dialog class="snp-perekaman-delete-dialog" x-ref="deleteDialog" aria-labelledby="{{ $dialogId }}-title"
        aria-describedby="{{ $dialogId }}-description" @cancel="if (deleting) $event.preventDefault()">
        <form method="POST" action="{{ route('snp.perekaman.destroy.permanent', $record) }}" class="space-y-4"
            @submit="if (deleting) $event.preventDefault(); else deleting = true">
            @csrf
            @method('DELETE')
            <div class="space-y-2">
                <h2 id="{{ $dialogId }}-title" class="text-lg font-bold">Hapus Permanen Surat SNP</h2>
                <p class="break-words font-semibold">{{ $confirmation }}</p>
                <p id="{{ $dialogId }}-description" class="text-sm text-slate-600">
                    Surat ini beserta {{ $butirCount }} butir, tanggapan, kompilasi, tindak lanjut, reviu, riwayat putaran, dan lampiran terkait akan dihapus permanen.
                </p>
            </div>

            <label class="block space-y-1 text-sm font-semibold">
                <span>Ketik {{ strtolower($confirmationLabel) }} yang ditampilkan</span>
                <input type="text" name="konfirmasi_nomor_surat" x-model="confirmation" required maxlength="255"
                    class="w-full rounded-xl border-slate-300 text-sm" autocomplete="off" spellcheck="false">
            </label>

            <label class="block space-y-1 text-sm font-semibold">
                <span>Alasan penghapusan</span>
                <textarea name="alasan" x-model="reason" required maxlength="1000" rows="3"
                    class="w-full rounded-xl border-slate-300 text-sm"></textarea>
            </label>

            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" class="snp-workflow-button" autofocus :disabled="deleting"
                    @click="$refs.deleteDialog.close()">Batal</button>
                <button type="submit" class="snp-workflow-button snp-perekaman-card__delete" disabled
                    :disabled="deleting || confirmation.trim() !== @js($confirmation) || !reason.trim()">Hapus Permanen</button>
            </div>
        </form>
    </dialog>
</div>
