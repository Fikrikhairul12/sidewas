@props(['paginator', 'options', 'action', 'label' => 'Butir per halaman'])

<form method="GET" action="{{ $action }}" class="flex flex-wrap items-center gap-2">
    @foreach (\Illuminate\Support\Arr::except(request()->query(), [$paginator->getPageName(), 'per_page']) as $name => $value)
        @if (is_scalar($value))
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach

    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
        {{ $label }}
        <select name="per_page" onchange="this.form.requestSubmit()"
            class="rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @foreach ($options as $option)
                <option value="{{ $option }}" @selected($paginator->perPage() === $option)>{{ $option }}</option>
            @endforeach
        </select>
    </label>

    <noscript>
        <button type="submit" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700">Terapkan</button>
    </noscript>
</form>
