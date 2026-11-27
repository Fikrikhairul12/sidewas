@props(['label', 'value', 'tone' => '', 'href' => null])

@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif class="card stat-card {{ $tone }}">
    <div class="stat-icon" aria-hidden="true">
        @isset ($icon)
            {{ $icon }}
        @else
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="5" y="3" width="14" height="18" rx="2"/>
                <path d="M9 8h6m-6 4h6m-6 4h4"/>
            </svg>
        @endisset
    </div>
    <div>
        <p class="stat-label">{{ $label }}</p>
        <p class="stat-value">{{ $value }}</p>
    </div>
</{{ $tag }}>
