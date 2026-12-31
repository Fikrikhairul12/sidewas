<fieldset class="mt-6 border-t border-slate-100 pt-5" data-perekaman-notification-fields>
    <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
        <input type="checkbox" name="kirim_notifikasi" value="1" x-model="notify"
            @change="$nextTick(() => loadEmailOptions())" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
        Kirim notifikasi
    </label>

    <div x-show="notify" x-cloak class="mt-4 space-y-3">
        <p class="text-sm font-semibold text-slate-700">Penerima email</p>
        <p id="snp-penerima-email-hint" class="text-xs text-slate-500">Pilih akun SIDEWAS atau masukkan alamat email. Tambahkan satu kolom untuk setiap penerima.</p>
        <datalist id="snp-penerima-email-options">
            <template x-for="option in emailOptions ?? []" :key="option.email">
                <option :value="option.email" x-text="option.name"></option>
            </template>
        </datalist>
        <template x-for="(recipient, index) in recipients" :key="recipient.id">
            <div class="flex items-center gap-2">
                <input type="email" :id="'snp-penerima-email-' + recipient.id" name="penerima_notifikasi[]" list="snp-penerima-email-options"
                    x-model="recipient.email" :required="notify" :disabled="!notify" maxlength="254"
                    :aria-label="'Alamat penerima ' + (index + 1)" aria-describedby="snp-penerima-email-hint"
                    class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                <button type="button" x-show="recipients.length > 1" @click="recipients.splice(index, 1)"
                    :aria-label="'Hapus penerima ' + (index + 1)" class="snp-workflow-button">Hapus</button>
            </div>
        </template>
        <button type="button" @click="addRecipient()" class="snp-workflow-button">Tambah penerima</button>
    </div>
</fieldset>
