<header class="workspace-header dashboard-header">
    <div class="workspace-container workspace-masthead">
        <a href="{{ route($snpLinks[0]['route']) }}" class="workspace-brand">
            <img class="workspace-emblem" src="{{ Vite::asset('resources/js/kunjungan/logo-sidewas.png') }}"
                width="612" height="242" alt="SIDEWAS">
            <span class="workspace-name">SNP Dewas</span>
        </a>

        <nav class="workspace-navbar" aria-label="Navigasi SNP Dewas" x-data
            x-init="$nextTick(() => { const active = $el.querySelector('[aria-current=page]'); if (active) $el.scrollLeft += Math.max(0, active.getBoundingClientRect().right - $el.getBoundingClientRect().right + 5); })">
            <ul>
                @foreach ($snpLinks as $link)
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

        <div class="workspace-header-actions">
            <button type="button" class="workspace-menu-button" data-workspace-toggle aria-controls="workspace-dialog"
                aria-haspopup="dialog" aria-expanded="false" aria-label="Buka Workspace">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M4 4h6v6H4zm10 0h6v6h-6zM4 14h6v6H4zm10 0h6v6h-6z" />
                </svg>
                <span>Workspace</span>
            </button>

            <div class="workspace-account" x-data="{ open: false }" @click.outside="open = false"
                @keydown.escape="if (open) { open = false; $refs.trigger.focus(); }">
                <button type="button" class="workspace-account-button" x-ref="trigger" @click="open = !open"
                    aria-label="Menu akun {{ $headerUser?->name }}" aria-controls="snp-account" aria-expanded="false"
                    :aria-expanded="open.toString()">
                    @if ($headerAvatarUrl)
                        <img class="workspace-avatar" src="{{ $headerAvatarUrl }}" alt="" referrerpolicy="no-referrer">
                    @else
                        <span class="workspace-avatar" aria-hidden="true">{{ Str::upper(Str::substr($headerUser?->name ?: 'S', 0, 1)) }}</span>
                    @endif
                    <span class="workspace-account-name">{{ $headerUser?->name }}</span>
                    @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'h-4 w-4'])
                </button>
                <div class="workspace-account-menu" id="snp-account" x-show="open" style="display: none">
                    <a href="{{ route('profile.edit') }}">Profil</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">Keluar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>
