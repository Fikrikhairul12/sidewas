@props(['title', 'homeUrl', 'user', 'accountName', 'accountEmail' => null, 'avatarUrl' => null])

<header class="workspace-header dashboard-header" data-navigation-header>
    <div @class(['workspace-container workspace-masthead', 'workspace-masthead--standalone' => ! isset($navigation)])>
        <a href="{{ $homeUrl }}" class="workspace-brand" aria-label="SIDEWAS {{ $title }}">
            <img class="workspace-emblem" src="{{ Vite::asset('resources/js/kunjungan/logo-sidewas.png') }}"
                width="612" height="242" alt="SIDEWAS">
            <span class="workspace-name">{{ $title }}</span>
        </a>

        {{ $navigation ?? '' }}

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
                    aria-label="Menu akun {{ $user?->name ?: $accountName }}" aria-controls="workspace-account-menu"
                    aria-expanded="false" :aria-expanded="open.toString()">
                    @if ($avatarUrl)
                        <img class="workspace-avatar" src="{{ $avatarUrl }}" alt="" referrerpolicy="no-referrer">
                    @else
                        <span class="workspace-avatar" aria-hidden="true">{{ Str::upper(Str::substr($user?->name ?: $accountName ?: 'S', 0, 1)) }}</span>
                    @endif
                    <span class="workspace-account-name">{{ $accountName }}</span>
                    @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'h-4 w-4'])
                </button>
                <div class="workspace-account-menu" id="workspace-account-menu" x-show="open" style="display: none">
                    @if ($accountEmail)
                        <p class="workspace-account-email">{{ $accountEmail }}</p>
                    @endif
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
