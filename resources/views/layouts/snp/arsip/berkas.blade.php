<div class="archive-file" x-data="{ fileSlot: {{ $slotExpression }} }">
    <div class="archive-file-name">
        @isset($labelExpression)
            <p class="archive-field-label" x-text="{{ $labelExpression }}"></p>
        @else
            <p class="archive-field-label">{{ $label }}</p>
        @endisset
        <p class="archive-muted" x-text="uploading[fileSlot] ? 'Mengunggah…' : (form.berkas[fileSlot]?.nama ?? 'Belum tersedia')"></p>
    </div>
    <div class="archive-file-actions">
        <a class="archive-link text-xs" x-show="form.berkas[fileSlot]?.url" :href="form.berkas[fileSlot]?.url">Unduh</a>
        <label class="archive-btn archive-file-pick">
            Pilih berkas
            <input type="file" :disabled="uploading[fileSlot] || saving" accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                @isset($labelExpression) :aria-label="'Pilih ' + ({{ $labelExpression }})" @else aria-label="Pilih {{ $label }}" @endisset
                @change="uploadDocument(fileSlot, $event.target)">
        </label>
        <button class="archive-link text-xs" type="button" x-show="form.berkas[fileSlot] || fileErrors[fileSlot]"
            :disabled="uploading[fileSlot]" @click="clearDocument(fileSlot)">Kosongkan</button>
    </div>
    <p class="archive-file-error" x-show="fileErrors[fileSlot]" x-text="fileErrors[fileSlot]" role="alert"></p>
</div>
