<div class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block min-w-0 text-sm font-semibold text-slate-700">Nomor Memo
            <input type="text" name="nomor_surat_direksi" maxlength="255"
                @if (isset($state)) x-model="{{ $state }}.nomor_surat_direksi" @else value="{{ old('nomor_surat_direksi') }}" @endif
                @if ($required ?? false) required @elseif (isset($previous)) :required="Boolean({{ $previous }}?.nomor_surat_direksi)" @endif
                class="mt-2 w-full rounded-xl border-slate-300">
        </label>
        <label class="block min-w-0 text-sm font-semibold text-slate-700">Tanggal Memo dari Direksi
            <input type="date" name="tanggal_surat_direksi"
                @if (isset($state)) x-model="{{ $state }}.tanggal_surat_direksi" @else value="{{ old('tanggal_surat_direksi') }}" @endif
                @if ($required ?? false) required @elseif (isset($previous)) :required="Boolean({{ $previous }}?.tanggal_surat_direksi)" @endif
                class="mt-2 w-full min-w-0 rounded-xl border-slate-300">
        </label>
    </div>
    <label class="block min-w-0 text-sm font-semibold text-slate-700">Perihal Memo
        <input type="text" name="perihal_memo" maxlength="255"
            @if (isset($state)) x-model="{{ $state }}.perihal_memo" @else value="{{ old('perihal_memo') }}" @endif
            class="mt-2 w-full rounded-xl border-slate-300">
    </label>
</div>
