<div class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block min-w-0 text-sm font-semibold text-slate-700">{{ $numberLabel }}
            <input type="text" name="{{ $numberField }}" maxlength="255" x-model="{{ $state }}.{{ $numberField }}"
                class="mt-2 w-full rounded-xl border-slate-300">
        </label>
        <label class="block min-w-0 text-sm font-semibold text-slate-700">{{ $dateLabel }}
            <input type="date" name="{{ $dateField }}" x-model="{{ $state }}.{{ $dateField }}"
                @isset($dateRequiredExpression) :required="{{ $dateRequiredExpression }}" @endisset
                class="mt-2 w-full min-w-0 rounded-xl border-slate-300">
        </label>
    </div>
    <label class="block min-w-0 text-sm font-semibold text-slate-700">Perihal Surat
        <input type="text" name="perihal_surat" maxlength="255" x-model="{{ $state }}.perihal_surat"
            class="mt-2 w-full rounded-xl border-slate-300">
    </label>
</div>
