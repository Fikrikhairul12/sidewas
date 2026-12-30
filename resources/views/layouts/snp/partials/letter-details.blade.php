@php($details = array_filter($details, fn ($value) => filled($value)))
@if ($details !== [])
    <dl class="mt-2 space-y-1 break-words text-xs text-slate-600">
        @foreach ($details as $label => $value)
            <div>
                <dt class="font-semibold">{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif
