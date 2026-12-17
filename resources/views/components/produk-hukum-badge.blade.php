@props(['kind', 'value'])

<span class="produk-hukum-badge" data-kind="{{ $kind }}" data-value="{{ $value }}">
    @if ($kind === 'visibility' && $value === 'rahasia')
        @include('layouts.sidebar-icon', ['icon' => 'lock', 'iconClass' => 'h-3.5 w-3.5'])
    @endif
    {{ $value === 'draft' ? 'Draf' : Str::headline($value) }}
</span>
