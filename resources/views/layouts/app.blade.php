@php
    $isWorkspaceApps = request()->routeIs('workspace.apps');
    $isStatistics = request()->routeIs('dashboard');
    $isSnp = request()->routeIs('snp.*');
    $isSnpOverview = request()->routeIs('snp.dashboard');
    $isSnpDashboard = $isSnpOverview || request()->routeIs('snp.dashboard.detail');
    $isSnpArchive = request()->routeIs('snp.arsip.*');
    $isProdukHukum = request()->routeIs('produk-hukum.*');
    $useCompactAccount = $isStatistics || $isProdukHukum;
    $useWorkspaceNavbar = $isSnp || $useCompactAccount;
    $pageTitle = match (true) {
        $isWorkspaceApps => 'Aplikasi Workspace | SIDEWAS',
        $isStatistics => 'Statistik Pengawasan | SIDEWAS',
        $isProdukHukum => 'Produk Hukum | SIDEWAS',
        request()->routeIs('snp.dashboard.detail') => 'Detil TL SNP | SIDEWAS',
        $isSnpDashboard => 'Dashboard SNP Dewas | SIDEWAS',
        request()->routeIs('snp.perekaman') => 'Perekaman SNP Dewas | SIDEWAS',
        $isSnpArchive => 'Arsip SNP | SIDEWAS',
        default => config('app.name', 'Laravel'),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $pageTitle }}</title>
    <link rel="icon" href="{{ asset('storage/images/icon-sidewas.png') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($useWorkspaceNavbar)
        @vite('resources/css/workspace-navbar.css')
    @endif
    @if ($isSnp)
        @vite('resources/css/snp.css')
    @endif
    @if ($isSnpOverview)
        @vite('resources/css/snp-dashboard.css')
    @endif
    @if ($isProdukHukum)
        @vite('resources/css/produk-hukum.css')
    @endif
</head>

<body class="font-sans antialiased">
    @php
        $headerUser = Auth::user();
        $headerName = $useCompactAccount && $headerUser?->email
            ? Str::before($headerUser->email, '@')
            : $headerUser?->name;
        $snpLinks = $isSnp ? \App\View\SnpNavigation::links($headerUser) : null;
        $headerAvatar = $headerUser?->avatar;
        $headerAvatarUrl = null;

        if ($headerAvatar) {
            $headerAvatarUrl = preg_match('/^(https?:)?\/\//', $headerAvatar)
                ? $headerAvatar
                : asset(str_starts_with($headerAvatar, 'storage/') ? $headerAvatar : 'storage/' . ltrim($headerAvatar, '/'));
        }
    @endphp

    <div class="min-h-screen bg-[#eef6fb]"
        style="
        background:
            radial-gradient(circle at 8% 45%, rgba(129, 196, 65, 0.18), transparent 32%),
            radial-gradient(circle at 82% 28%, rgba(29, 117, 185, 0.16), transparent 34%),
            linear-gradient(135deg, #f7fbf7 0%, #eef6fb 45%, #f4f8ff 100%);
    ">
        {{-- Sidebar --}}
        @include('layouts.sidebar')

        {{-- Main Content --}}
        <div @class([
            'sidewas-workspace-main flex min-h-screen flex-col',
            'workspace-navbar-layout' => $useWorkspaceNavbar,
            'produk-hukum-layout' => $isProdukHukum,
            'snp-workspace' => $isSnp,
            'snp-dashboard-page' => $isSnpOverview,
        ])>

            {{-- Top Header --}}
            @if ($useWorkspaceNavbar)
                <x-workspace-navbar
                    :title="$isSnp ? 'SNP Dewas' : ($isProdukHukum ? 'Produk Hukum' : 'Statistik Pengawasan')"
                    :home-url="route($isProdukHukum ? 'produk-hukum.index' : ($snpLinks[0]['route'] ?? 'dashboard'))"
                    :user="$headerUser"
                    :account-name="$headerName"
                    :account-email="$useCompactAccount ? $headerUser?->email : null"
                    :avatar-url="$isSnp ? $headerAvatarUrl : null"
                >
                    @if ($isSnp)
                        <x-slot:navigation>
                            @include('layouts.snp.navbar', ['links' => $snpLinks])
                        </x-slot:navigation>
                    @endif
                </x-workspace-navbar>
            @else
            <header class="sticky top-0 z-30 border-b border-gray-200 bg-white" data-navigation-header>
                <div class="flex h-20 items-center justify-between gap-3 px-4 sm:px-8">
                    <button type="button" data-workspace-toggle aria-controls="workspace-dialog" aria-haspopup="dialog" aria-expanded="false" aria-label="Buka Workspace"
                        @class([
                            'inline-flex shrink-0 items-center rounded-md transition',
                            'gap-2 bg-sidewas-blue px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700' => ! $isWorkspaceApps,
                            'gap-2 p-2 text-xl font-extrabold text-[#101b4e] hover:bg-blue-50 sm:gap-4 sm:text-2xl' => $isWorkspaceApps,
                        ])>
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        @if ($isWorkspaceApps)
                            <span class="grid h-8 w-8 grid-cols-2 grid-rows-2 gap-0.5 sm:ml-2 sm:h-10 sm:w-10" aria-hidden="true">
                                <span class="rounded bg-sky-500"></span>
                                <span class="rounded bg-teal-400"></span>
                                <span class="rounded bg-blue-700"></span>
                                <span class="rounded bg-sky-400"></span>
                            </span>
                        @endif
                        Workspace
                    </button>

                    <div x-data="{ openUserMenu: false }" class="relative min-w-0">
                        <button type="button" @click="openUserMenu = !openUserMenu"
                            @click.outside="openUserMenu = false"
                            aria-label="Menu akun {{ $headerUser?->email ?? $headerUser?->name }}"
                            class="inline-flex max-w-full items-center gap-3 rounded-md px-3 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                            @if ($headerAvatarUrl)
                                <img src="{{ $headerAvatarUrl }}"
                                    alt="{{ $headerUser?->name ? 'Avatar ' . $headerUser->name : 'Avatar user' }}"
                                    class="h-10 w-10 shrink-0 rounded-full border border-blue-100 object-cover shadow"
                                    referrerpolicy="no-referrer">
                            @else
                                <div
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-sidewas-blue text-white shadow">
                                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M15.75 7.5a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a8.25 8.25 0 0 1 15 0" />
                                    </svg>
                                </div>
                            @endif
                            <span @class(['min-w-0 truncate', 'hidden sm:inline' => $attributes->get('compact-header', false)])>
                                {{ $headerUser?->email ?? $headerUser?->name }}
                            </span>

                            <svg class="h-4 w-4 shrink-0 text-gray-500 transition-transform"
                                :class="{ 'rotate-180': openUserMenu }" fill="none" stroke="currentColor"
                                stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" />
                            </svg>
                        </button>

                        <div x-show="openUserMenu" x-transition
                            class="absolute right-0 mt-2 w-48 overflow-hidden rounded-md border border-gray-200 bg-white shadow-lg"
                            style="display: none;">
                            <a href="{{ route('profile.edit') }}"
                                class="block px-4 py-3 text-sm text-gray-700 transition hover:bg-gray-100">
                                Profil
                            </a>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf

                                <button type="submit"
                                    class="block w-full px-4 py-3 text-left text-sm text-red-600 transition hover:bg-red-50">
                                    Keluar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>
            @endif

            {{ $sectionNavigation ?? '' }}

            {{-- Optional Breeze Header --}}
            @isset($header)
                <div class="bg-white shadow">
                    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </div>
            @endisset

            {{-- Page Content --}}
            <main @class([
                'flex-1',
                'workspace-container snp-dashboard' => $isSnpDashboard,
                'workspace-container py-6 sm:py-8' => $isSnpArchive,
                'statistics-workspace p-4 sm:p-6 xl:px-8' => $isStatistics,
                'statistics-workspace produk-hukum-workspace' => $isProdukHukum,
                'bg-[#e9f2fc] px-5 py-8 sm:px-10 lg:px-16 lg:py-12 xl:px-[7.5vw]' => $isWorkspaceApps,
                'p-8' => ! $isSnpDashboard && ! $isSnpArchive && ! $isStatistics && ! $isWorkspaceApps && ! $isProdukHukum,
            ])>
                {{ $slot }}
            </main>

            {{-- Footer --}}
            <footer class="border-t border-gray-200 bg-white px-8 py-4">
                <div class="flex flex-col gap-2 text-sm text-gray-500 md:flex-row md:items-center md:justify-between">
                    <p>
                        &copy; {{ date('Y') }} Sekretariat Dewan Pengawas. Seluruh hak cipta dilindungi.
                    </p>

                    <a href="https://mail.google.com/mail/?view=cm&fs=1&to=pepd.sekdewas@bpjsketenagakerjaan.go.id"
                        class="font-semibold text-sidewas-blue transition hover:text-blue-700 hover:underline"
                        target="_blank">
                        Hubungi Kami
                    </a>
                </div>
            </footer>
        </div>
    </div>
    <x-navigation-loading />
    @stack('modals')
    @if (! $isSnpDashboard && request()->routeIs('snp.*', 'ragab.*', 'rawas.*', 'djsn.*', 'eksternal.*', 'administrasi.pengajuan.*'))
        <x-snp-butir-reader />
    @endif
</body>

</html>
