@php
    $links = [
        ['Dashboard', 'kunjungan.dashboard', ['kunjungan.dashboard'], true],
        ['Daftar', 'kunjungan.visits.index', ['kunjungan.visits.index', 'kunjungan.visits.show', 'kunjungan.visits.edit'], true],
        ['Ajukan', 'kunjungan.visits.create', ['kunjungan.visits.create'], $user?->canCreateKunjungan()],
        ['Kalender', 'kunjungan.calendar', ['kunjungan.calendar'], true],
        ['Peta', 'kunjungan.map', ['kunjungan.map'], true],
        ['Persetujuan', 'kunjungan.approvals.index', ['kunjungan.approvals.*'], $user?->canModerateKunjungan()],
    ];
@endphp

<nav class="workspace-navbar" aria-label="Navigasi Kunjungan Kerja">
    <ul>
        @foreach ($links as [$label, $route, $patterns, $allowed])
            @if ($allowed)
                <li>
                    <a href="{{ route($route) }}" @if (request()->routeIs(...$patterns)) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endif
        @endforeach
    </ul>
</nav>
