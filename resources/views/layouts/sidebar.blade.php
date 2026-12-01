@php
    $user = auth()->user();
    $reviuPutaran = \App\Services\ReviuPutaranService::enabled();
    $showTindakLanjut = ! $reviuPutaran || \App\Services\IsianUnitTahapService::enabled();
    $isSuperAdmin = $user?->isSuperAdmin() ?? false;

    $link = static fn (string $label, string $route, string $match, bool $available, string $icon = 'document'): array => compact(
        'label', 'route', 'match', 'available', 'icon',
    );
    $module = static fn (string $label, string $match, array $children): array => [
        'label' => $label,
        'match' => $match,
        'children' => $children,
        'available' => in_array(true, array_column($children, 'available'), true),
        'icon' => 'document',
    ];

    $groups = [
        'Ringkasan' => [
            $link('Statistik', 'dashboard', 'dashboard', true, 'statistics'),
        ],
        'Pengawasan' => [
            $module('SNP Dewas', 'snp.*', [
                $link('Perekaman', 'snp.perekaman', 'snp.perekaman', $user?->canAccessSnpPerekaman() ?? false),
                $link('Tanggapan', 'snp.tanggapan.index', 'snp.tanggapan.*', $user?->canAccessSnpTanggapan() ?? false),
                ...($showTindakLanjut ? [$link('Tindak Lanjut', 'snp.tindak-lanjut.index', 'snp.tindak-lanjut.*', $user?->canAccessSnpTindakLanjut() ?? false)] : []),
                $link('Kompilasi', 'snp.kompilasi.index', 'snp.kompilasi.*', $user?->canAccessSnpKompilasi() ?? false),
                $link('Reviu', 'snp.reviu.index', 'snp.reviu.*', $user?->canAccessSnpReview() ?? false),
                $link('Cetak Laporan', 'snp.report.index', 'snp.report.*', $user?->canAccessSnpReport() ?? false),
            ]),
            $module('Ragab', 'ragab.*', [
                $link('Perekaman', 'ragab.perekaman', 'ragab.perekaman', $user?->canAccessRagabPerekaman() ?? false),
                $link('Tindak Lanjut', 'ragab.tindak-lanjut.index', 'ragab.tindak-lanjut.*', $user?->canAccessRagabTindakLanjut() ?? false),
                $link('Reviu', 'ragab.reviu.index', 'ragab.reviu.*', $user?->canAccessRagabReview() ?? false),
                $link('Cetak Laporan', 'ragab.report.index', 'ragab.report.*', $user?->canAccessRagabReport() ?? false),
            ]),
            $module('Rawas', 'rawas.*', [
                $link('Perekaman', 'rawas.perekaman', 'rawas.perekaman', $user?->canAccessRawasPerekaman() ?? false),
                $link('Tindak Lanjut', 'rawas.tindak-lanjut.index', 'rawas.tindak-lanjut.*', $user?->canAccessRawasTindakLanjut() ?? false),
                $link('Reviu', 'rawas.reviu.index', 'rawas.reviu.*', $user?->canAccessRawasReview() ?? false),
                $link('Cetak Laporan', 'rawas.report.index', 'rawas.report.*', $user?->canAccessRawasReport() ?? false),
            ]),
            $module('Rekomendasi DJSN', 'djsn.*', [
                $link('Perekaman', 'djsn.perekaman', 'djsn.perekaman', $user?->canAccessDjsnPerekaman() ?? false),
                $link('Tanggapan', 'djsn.tanggapan.index', 'djsn.tanggapan.*', $user?->canAccessDjsnTanggapan() ?? false),
                ...($showTindakLanjut ? [$link('Tindak Lanjut', 'djsn.tindak-lanjut.index', 'djsn.tindak-lanjut.*', $user?->canAccessDjsnTindakLanjut() ?? false)] : []),
                ...($reviuPutaran && $user?->canAccessDjsnKompilasi()
                    ? [$link('Kompilasi', 'djsn.kompilasi.index', 'djsn.kompilasi.*', true)]
                    : []),
                $link('Reviu', 'djsn.reviu.index', 'djsn.reviu.*', $user?->canAccessDjsnReview() ?? false),
                $link('Cetak Laporan', 'djsn.report.index', 'djsn.report.*', $user?->canAccessDjsnReport() ?? false),
            ]),
        ],
        'Kegiatan & Referensi' => [
            $module('Rapat Eksternal', 'eksternal.*', [
                $link('Perekaman', 'eksternal.perekaman', 'eksternal.perekaman', $user?->canAccessEksternalPerekaman() ?? false),
                $link('Tindak Lanjut', 'eksternal.tindak-lanjut.index', 'eksternal.tindak-lanjut.*', $user?->canAccessEksternalTindakLanjut() ?? false),
                $link('Reviu', 'eksternal.reviu.index', 'eksternal.reviu.*', $user?->canAccessEksternalReview() ?? false),
                $link('Cetak Laporan', 'eksternal.report.index', 'eksternal.report.*', $user?->canAccessEksternalReport() ?? false),
            ]),
            $link('Kunjungan Kerja', 'kunjungan.dashboard', 'kunjungan.*', $user?->canAccessKunjungan() ?? false),
            $link('Produk Hukum', 'produk-hukum.index', 'produk-hukum.*', $user?->canAccessProdukHukum() ?? false),
        ],
        'Administrasi' => [
            $link('Manajemen User', 'administrasi.manajemen-user.index', 'administrasi.manajemen-user.*', $user?->canAccessManajemenUser() ?? false, 'users'),
            $link('Manajemen Unit Kerja', 'administrasi.manajemen-direktorat.index', 'administrasi.manajemen-direktorat.*', $isSuperAdmin, 'building'),
            $link('Manajemen Cluster', 'administrasi.manajemen-cluster.index', 'administrasi.manajemen-cluster.*', $isSuperAdmin, 'cluster'),
            $link('Pengajuan', 'administrasi.pengajuan.index', 'administrasi.pengajuan.*', $user?->canAccessPengajuan() ?? false, 'submission'),
        ],
    ];
@endphp

<dialog id="workspace-dialog" class="sidewas-sidebar" aria-labelledby="workspace-drawer-title"
    data-workspace-preference="sidewas.workspace.expanded">
    <header class="sidewas-sidebar-header">
        <div class="sidewas-sidebar-brand">
            <strong>SIDEWAS</strong>
            <h2 id="workspace-drawer-title">Workspace</h2>
        </div>
        <button type="button" class="sidewas-sidebar-toggle" data-workspace-toggle data-workspace-panel-toggle
            aria-controls="workspace-dialog" aria-label="Tutup Workspace">
            @include('layouts.sidebar-icon', ['icon' => 'collapse', 'iconClass' => 'sidewas-sidebar-collapse'])
            @include('layouts.sidebar-icon', ['icon' => 'close', 'iconClass' => 'sidewas-sidebar-close'])
        </button>
    </header>

    <nav class="sidewas-sidebar-nav" aria-label="Navigasi Workspace">
        @foreach ($groups as $group => $items)
            @php($visible = array_filter($items, fn (array $item): bool => $item['available']))
            @continue($visible === [])
            <section class="sidewas-sidebar-group" aria-labelledby="workspace-group-{{ $loop->index }}">
                <h3 id="workspace-group-{{ $loop->index }}" class="sidewas-sidebar-category">{{ $group }}</h3>
                @foreach ($visible as $item)
                    @php($active = request()->routeIs($item['match']))
                    @if (isset($item['children']))
                        <details class="sidewas-sidebar-module" @if ($active) open @endif>
                            <summary class="sidewas-sidebar-item" aria-label="{{ $item['label'] }}"
                                data-workspace-tooltip @if ($active) data-active @endif>
                                @include('layouts.sidebar-icon', ['icon' => $item['icon']])
                                <span class="sidewas-sidebar-label">{{ $item['label'] }}</span>
                                @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'sidewas-sidebar-chevron'])
                            </summary>
                            <ul class="sidewas-sidebar-submenu">
                                @foreach ($item['children'] as $child)
                                    <li>
                                        @if ($child['available'])
                                            <a href="{{ route($child['route']) }}" class="sidewas-sidebar-subitem"
                                                @if (request()->routeIs($child['match'])) aria-current="page" @endif>
                                                {{ $child['label'] }}
                                            </a>
                                        @else
                                            <span class="sidewas-sidebar-subitem" aria-disabled="true">{{ $child['label'] }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @else
                        <a href="{{ route($item['route']) }}" class="sidewas-sidebar-item" aria-label="{{ $item['label'] }}"
                            data-workspace-tooltip @if ($active) aria-current="location" @endif>
                            @include('layouts.sidebar-icon', ['icon' => $item['icon']])
                            <span class="sidewas-sidebar-label">{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </section>
        @endforeach
    </nav>
    <span class="sidewas-sidebar-tooltip" data-workspace-label aria-hidden="true" hidden></span>
</dialog>

<script>
    (() => {
        const panel = document.getElementById('workspace-dialog');
        try {
            document.documentElement.toggleAttribute('data-workspace-expanded', localStorage.getItem(panel.dataset.workspacePreference) === 'true');
        } catch { }
        if (matchMedia('(min-width: 1024px)').matches) {
            panel.setAttribute('open', '');
        }
    })();
</script>
