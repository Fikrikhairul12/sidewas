<div class="snp-stack" aria-hidden="true">
    @foreach ($states as $key => $label)
        @if ($row[$key] > 0)
            <span style="--share: {{ $row[$key] }}; --segment: var(--snp-{{ $key }})"></span>
        @endif
    @endforeach
</div>
