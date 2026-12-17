@php
    $catalogQuery = array_filter(request()->only([
        'keyword', 'bidang_pengaturan', 'jenis_bentuk_peraturan', 'tahun_peraturan', 'status_peraturan', 'page',
    ]), fn ($value) => is_scalar($value) && filled($value));
@endphp

@if ($produkHukums->isNotEmpty())
    <table class="produk-hukum-table" role="table">
        <caption class="sr-only">Daftar produk hukum beserta sifat dokumen, status peraturan, dan aksi.</caption>
        <colgroup>
            <col class="produk-hukum-col-order">
            <col class="produk-hukum-col-title">
            <col class="produk-hukum-col-number">
            <col class="produk-hukum-col-year">
            <col class="produk-hukum-col-type">
            <col class="produk-hukum-col-visibility">
            <col class="produk-hukum-col-status">
            <col class="produk-hukum-col-actions">
        </colgroup>
        <thead role="rowgroup">
            <tr role="row">
                <th scope="col" role="columnheader">No.</th>
                <th scope="col" role="columnheader">Produk Hukum</th>
                <th scope="col" role="columnheader">Nomor Peraturan</th>
                <th scope="col" role="columnheader">Tahun</th>
                <th scope="col" role="columnheader">Jenis / Bidang</th>
                <th scope="col" role="columnheader">Sifat Dokumen</th>
                <th scope="col" role="columnheader">Status Peraturan</th>
                <th scope="col" role="columnheader">Aksi</th>
            </tr>
        </thead>
        <tbody role="rowgroup">
            @foreach ($produkHukums as $produk)
                @php
                    $canAccessProduk = $produk->sifat_dokumen === 'publik'
                        || $canViewRahasiaProdukHukum
                        || in_array((int) $produk->id, $approvedAccessIds, true);
                    $pendingAccess = in_array((int) $produk->id, $pendingAccessIds, true);
                    $pendingDelete = in_array((int) $produk->id, $pendingDeleteIds, true);
                    $detailUrl = $canAccessProduk ? route('produk-hukum.show', ['produkHukum' => $produk] + $catalogQuery) : null;
                @endphp
                <tr role="row">
                    <td role="cell" class="produk-hukum-row-order">
                        <span class="produk-hukum-mobile-label" aria-hidden="true">No.</span>
                        {{ $produkHukums->firstItem() + $loop->index }}
                    </td>
                    <th scope="row" role="rowheader" class="produk-hukum-row-title">
                        <div class="produk-hukum-entry">
                            <span class="statistics-dashboard__icon">
                                @include('layouts.sidebar-icon', ['icon' => 'file', 'iconClass' => 'h-5 w-5'])
                            </span>
                            <div class="produk-hukum-entry-copy">
                                @if ($detailUrl)
                                    <a href="{{ $detailUrl }}" class="produk-hukum-entry-title">{{ $produk->judul }}</a>
                                @else
                                    <p class="produk-hukum-entry-title">{{ $produk->judul }}</p>
                                @endif
                                <div class="produk-hukum-entry-meta">
                                    @if (filled($produk->kode_produk_hukum))
                                        <span class="produk-hukum-registry">{{ $produk->kode_produk_hukum }}</span>
                                    @endif
                                    @if ($canAccessProduk)
                                        <span class="produk-hukum-attachment-count">
                                            @include('layouts.sidebar-icon', ['icon' => 'attachment', 'iconClass' => 'h-3.5 w-3.5'])
                                            {{ $produk->files_count }} lampiran
                                        </span>
                                    @endif
                                </div>
                                @if (! $canAccessProduk && $produk->sifat_dokumen === 'rahasia')
                                    <p class="produk-hukum-entry-restricted">Detail memerlukan persetujuan akses.</p>
                                @endif
                            </div>
                        </div>
                    </th>
                    <td role="cell" class="produk-hukum-row-number">
                        <span class="produk-hukum-mobile-label" aria-hidden="true">Nomor Peraturan</span>
                        {{ $produk->nomor_peraturan_keputusan ?? '–' }}
                    </td>
                    <td role="cell" class="produk-hukum-row-year">
                        <span class="produk-hukum-mobile-label" aria-hidden="true">Tahun</span>
                        {{ $produk->tahun_peraturan ?? '–' }}
                    </td>
                    <td role="cell" class="produk-hukum-row-type">
                        <span class="produk-hukum-mobile-label" aria-hidden="true">Jenis / Bidang</span>
                        <p class="produk-hukum-type-name">{{ $produk->jenis_bentuk_peraturan ?? '–' }}</p>
                        <p class="produk-hukum-muted">{{ $produk->bidang_pengaturan ? 'Bidang: ' . $produk->bidang_pengaturan : 'Bidang: –' }}</p>
                    </td>
                    <td role="cell" class="produk-hukum-row-visibility">
                        <span class="produk-hukum-mobile-label" aria-hidden="true">Sifat Dokumen</span>
                        <x-produk-hukum-badge kind="visibility" :value="$produk->sifat_dokumen ?: 'publik'" />
                    </td>
                    <td role="cell" class="produk-hukum-row-status">
                        <span class="produk-hukum-mobile-label" aria-hidden="true">Status Peraturan</span>
                        <x-produk-hukum-badge kind="status" :value="$produk->status_peraturan ?: 'draft'" />
                    </td>
                    <td role="cell" class="produk-hukum-row-actions">
                        <div class="produk-hukum-row-tools">
                            @if ($detailUrl)
                                <a href="{{ $detailUrl }}" aria-label="Detail {{ $produk->kode_produk_hukum }}"
                                    class="statistics-dashboard__button produk-hukum-button-compact produk-hukum-detail-button">
                                    Detail
                                    @include('layouts.sidebar-icon', ['icon' => 'arrow-right', 'iconClass' => 'h-3.5 w-3.5'])
                                </a>
                            @elseif ($pendingAccess)
                                <button type="button" disabled class="statistics-dashboard__button produk-hukum-button-compact">
                                    Menunggu Approval
                                </button>
                            @else
                                <form method="POST" action="{{ route('produk-hukum.request-access', $produk->id) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="Mengajukan akses lihat produk hukum rahasia.">
                                    <button type="submit" class="statistics-dashboard__button produk-hukum-button-compact produk-hukum-access-button">
                                        Ajukan Akses
                                    </button>
                                </form>
                            @endif

                            @if ($canDeleteProdukHukum)
                                <details class="produk-hukum-row-menu" x-data
                                    @click.outside="$el.open = false"
                                    @keydown.escape="if ($el.open) { $el.open = false; $refs.trigger.focus(); }">
                                    <summary x-ref="trigger" aria-label="Aksi lainnya untuk {{ $produk->kode_produk_hukum }}"
                                        class="statistics-dashboard__button produk-hukum-button-compact">
                                        @include('layouts.sidebar-icon', ['icon' => 'ellipsis', 'iconClass' => 'h-4 w-4'])
                                    </summary>
                                    <div class="produk-hukum-row-menu-panel">
                                        @if ($pendingDelete)
                                            <button type="button" disabled>Menunggu Hapus</button>
                                        @else
                                            <form method="POST" action="{{ route('produk-hukum.request-delete', $produk->id) }}"
                                                onsubmit="return confirm('Ajukan penghapusan Produk Hukum ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="reason" value="Mengajukan hapus Produk Hukum.">
                                                <button type="submit" aria-label="Hapus {{ $produk->kode_produk_hukum }}">
                                                    @include('layouts.sidebar-icon', ['icon' => 'trash', 'iconClass' => 'h-4 w-4'])
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@else
    <div class="produk-hukum-empty">
        <span class="statistics-dashboard__icon">
            @include('layouts.sidebar-icon', ['icon' => ($collectionTotal ?? 0) ? 'search' : 'archive', 'iconClass' => 'h-6 w-6'])
        </span>
        @if ($produkHukums->total())
            <h3>Halaman ini kosong</h3>
            <a href="{{ $produkHukums->url(1) }}" class="statistics-dashboard__button">Ke halaman pertama</a>
        @elseif ($collectionTotal ?? 0)
            <h3>Tidak ada hasil pencarian</h3>
            <p>Coba kata kunci lain atau reset filter.</p>
            <a href="{{ route('produk-hukum.index') }}" class="statistics-dashboard__button">Reset filter</a>
        @else
            <h3>Belum ada produk hukum</h3>
            <p>Dokumen yang ditambahkan akan muncul di sini.</p>
            @if ($canCreateProdukHukum ?? false)
                <button type="button" @click="openCreateModal = true" class="statistics-dashboard__button statistics-dashboard__button--primary">
                    @include('layouts.sidebar-icon', ['icon' => 'plus', 'iconClass' => 'h-4 w-4'])
                    Tambah Produk Hukum
                </button>
            @endif
        @endif
    </div>
@endif

<footer class="produk-hukum-pagination">
    @if ($produkHukums->isNotEmpty())
        <p>Menampilkan <strong>{{ number_format($produkHukums->firstItem(), 0, ',', '.') }}–{{ number_format($produkHukums->lastItem(), 0, ',', '.') }}</strong>
            dari <strong>{{ number_format($produkHukums->total(), 0, ',', '.') }}</strong> dokumen.</p>
    @else
        <p>0 dokumen ditampilkan.</p>
    @endif
    @include('layouts.partials.compact-pagination', ['paginator' => $produkHukums, 'workflowNavigation' => true])
</footer>
