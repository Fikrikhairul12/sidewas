@props(['title'])

@php
    $user = auth()->user();
    $avatar = $user?->avatar;
    if ($avatar && ! preg_match('/^(https?:)?\/\//', $avatar)) {
        $avatar = asset(str_starts_with($avatar, 'storage/') ? $avatar : 'storage/'.ltrim($avatar, '/'));
    }
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | SIDEWAS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/css/kunjungan.css', 'resources/js/kunjungan.js'])
</head>

<body class="kunjungan-workspace antialiased">
    <a href="#kunjungan-content" class="workspace-skip-link">Langsung ke konten</a>

    <header class="workspace-header">
        <div class="workspace-container workspace-masthead">
            <a href="{{ route('kunjungan.dashboard') }}" class="workspace-brand" aria-label="SIDEWAS, Dashboard Kunjungan Kerja">
                <span class="workspace-wordmark">SIDEWAS</span>
                <span class="workspace-name">Kunjungan Kerja</span>
            </a>

            <div class="workspace-header-actions">
                <button type="button" class="workspace-menu-button" data-dialog-open="workspace-dialog"
                    aria-controls="workspace-dialog" aria-haspopup="dialog" aria-expanded="false" aria-label="Buka Integrated Workspace">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                    <span>Workspace</span>
                </button>

                <div class="workspace-account" x-data="{ open: false }" @click.outside="open = false"
                    @keydown.escape.stop="open && (open = false, $refs.trigger.focus())">
                    <button type="button" class="workspace-account-button" x-ref="trigger" @click="open = !open"
                        aria-label="Menu akun {{ $user?->name }}" aria-controls="kunjungan-account" :aria-expanded="open">
                        @if ($avatar)
                            <img class="workspace-avatar" src="{{ $avatar }}" alt="" referrerpolicy="no-referrer">
                        @else
                            <span class="workspace-avatar" aria-hidden="true">{{ Str::upper(Str::substr($user?->name ?: 'S', 0, 1)) }}</span>
                        @endif
                        <span class="workspace-account-name">{{ $user?->name }}</span>
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    <div id="kunjungan-account" class="workspace-account-menu" x-show="open" x-transition.opacity style="display: none">
                        <a href="{{ route('profile.edit') }}">Profil</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="workspace-container">
            @include('kunjungan.navigation', ['user' => $user])
        </div>
    </header>

    <dialog id="workspace-dialog" class="workspace-drawer" aria-labelledby="workspace-drawer-title">
        @include('layouts.sidebar', ['overlayNavigation' => true])
    </dialog>

    <main id="kunjungan-content" class="workspace-container workspace-content" tabindex="-1">
        @if (session('success'))
            <div class="workspace-notice success" role="status">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="workspace-notice error" role="alert">{{ $errors->first() }}</div>
        @endif

        {{ $slot }}
    </main>

    <footer class="workspace-footer">
        <div class="workspace-container">
            <p>&copy; {{ date('Y') }} Sekretariat Dewan Pengawas</p>
            <a href="https://mail.google.com/mail/?view=cm&fs=1&to=pepd.sekdewas@bpjsketenagakerjaan.go.id" target="_blank" rel="noopener">Hubungi Kami</a>
        </div>
    </footer>

    @if (request()->routeIs('kunjungan.visits.show', 'kunjungan.approvals.index'))
        <x-kunjungan.action-dialog id="workflow-confirm" title="Konfirmasi tindakan" aria-describedby="workflow-confirm-prompt">
            <p id="workflow-confirm-prompt" data-confirm-message></p>
            <div class="form-actions">
                <button class="btn btn-light" type="button" data-dialog-close>Batal</button>
                <button class="btn btn-primary" type="button" data-confirm-submit>Lanjutkan</button>
            </div>
        </x-kunjungan.action-dialog>
    @endif
    @stack('modals')
</body>
</html>
