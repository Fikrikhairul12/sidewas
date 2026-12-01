<span class="snp-rank-track" aria-hidden="true">
    <span class="snp-rank-fill" style="--bar-width: {{ $width }}%">
        @foreach ($colors as $status => $color)
            @if (($parts[$status] ?? 0) > 0)
                <span style="--share: {{ $parts[$status] }}; --segment: {{ $color }}"
                    title="{{ $labels[$status] }} · {{ $number($parts[$status]) }}"></span>
            @endif
        @endforeach
    </span>
</span>
