<nav class="workspace-navbar" aria-label="Navigasi SNP Dewas" x-data
    x-init="$nextTick(() => { const active = $el.querySelector('[aria-current=page]'); if (active) $el.scrollLeft += Math.max(0, active.getBoundingClientRect().right - $el.getBoundingClientRect().right + 5); })">
    <ul>
        @foreach ($links as $link)
            @php($active = request()->routeIs($link['match']))
            <li>
                <a href="{{ route($link['route']) }}" @if ($active) aria-current="page" @endif>
                    @if ($active)
                        <span class="workspace-nav-indicator" aria-hidden="true"></span>
                    @endif
                    {{ $link['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
