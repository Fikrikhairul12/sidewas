@php
    $catalogQuery = array_filter(request()->only([
        'keyword', 'bidang_pengaturan', 'jenis_bentuk_peraturan', 'tahun_peraturan', 'status_peraturan', 'page',
    ]), fn ($value) => is_scalar($value) && filled($value));
    $jenisLabel = $produkHukum->jenis_bentuk_peraturan ?: 'Jenis peraturan belum dicantumkan';
    if ($produkHukum->singkatan_peraturan) {
        $jenisLabel .= ' (' . $produkHukum->singkatan_peraturan . ')';
    }
    $metadataSections = [
        'Identitas Peraturan' => [
            ['Kode Produk Hukum', $produkHukum->kode_produk_hukum],
            ['Tahun Peraturan', $produkHukum->tahun_peraturan],
            ['Judul', $produkHukum->judul, true],
            ['Jenis / Bentuk Peraturan', $produkHukum->jenis_bentuk_peraturan],
            ['Singkatan Peraturan', $produkHukum->singkatan_peraturan],
            ['Nomor Peraturan / Keputusan', $produkHukum->nomor_peraturan_keputusan, true],
        ],
        'Informasi Penerbitan' => [
            ['Tanggal Penetapan', $produkHukum->tanggal_penetapan?->locale('id')->translatedFormat('d F Y')],
            ['Tanggal Diundangkan', $produkHukum->tanggal_diundangkan?->locale('id')->translatedFormat('d F Y')],
            ['Sumber LN/TBN', $produkHukum->sumber_ln_tbn, true],
            ['Sumber TLN/TBN', $produkHukum->sumber_tln_tbn, true],
        ],
        'Klasifikasi' => [
            ['Bidang Pengaturan', $produkHukum->bidang_pengaturan, true],
            ['Subjek', $produkHukum->subjek, true],
        ],
    ];
@endphp

<x-app-layout>
    <div class="workspace-container produk-hukum produk-hukum-detail-page">
        <div>
            <a href="{{ route('produk-hukum.index', $catalogQuery) }}" class="produk-hukum-back">
                @include('layouts.sidebar-icon', ['icon' => 'arrow-left', 'iconClass' => 'h-4 w-4'])
                Kembali ke Produk Hukum
            </a>
        </div>

        <header class="statistics-dashboard__surface statistics-dashboard__welcome produk-hukum-regulation">
            <div class="produk-hukum-regulation-heading">
                <span class="statistics-dashboard__icon produk-hukum-regulation-icon">
                    @include('layouts.sidebar-icon', ['icon' => 'file', 'iconClass' => 'h-6 w-6'])
                </span>
                <div>
                    <p class="produk-hukum-regulation-kind">
                        {{ $jenisLabel }}
                        @if ($produkHukum->nomor_peraturan_keputusan)
                            <span aria-hidden="true">·</span> Nomor {{ $produkHukum->nomor_peraturan_keputusan }}
                        @endif
                    </p>
                    <h1>{{ $produkHukum->judul }}</h1>
                    <p class="produk-hukum-regulation-code">
                        <span class="produk-hukum-registry">{{ $produkHukum->kode_produk_hukum }}</span>
                        @if ($produkHukum->tahun_peraturan)
                            <span>Tahun {{ $produkHukum->tahun_peraturan }}</span>
                        @endif
                    </p>
                </div>
            </div>
            <div class="produk-hukum-regulation-badges">
                <x-produk-hukum-badge kind="status" :value="$produkHukum->status_peraturan ?: 'draft'" />
                <x-produk-hukum-badge kind="visibility" :value="$produkHukum->sifat_dokumen ?: 'publik'" />
            </div>
        </header>

        <div class="produk-hukum-detail-grid">
            <section class="statistics-dashboard__surface produk-hukum-panel produk-hukum-documents" aria-labelledby="produk-hukum-documents-title">
                <header class="produk-hukum-panel-heading">
                    <span class="statistics-dashboard__icon">
                        @include('layouts.sidebar-icon', ['icon' => 'attachment', 'iconClass' => 'h-5 w-5'])
                    </span>
                    <div>
                        <h2 id="produk-hukum-documents-title">Dokumen dan Lampiran</h2>
                        <p>{{ $produkHukum->files->count() }} file atau tautan</p>
                    </div>
                </header>

                @if ($produkHukum->files->isNotEmpty())
                    <ul class="produk-hukum-files">
                        @foreach ($produkHukum->files as $file)
                            @php
                                $isLink = $file->bentuk_file === 'link';
                                $fileName = $file->nama_file ?: 'Dokumen Produk Hukum';
                                $format = $isLink ? null : Str::upper(pathinfo($fileName, PATHINFO_EXTENSION));
                                $fileSize = ! $isLink && $file->ukuran_file !== null
                                    ? ($file->ukuran_file >= 1048576
                                        ? number_format($file->ukuran_file / 1048576, 2, ',', '.') . ' MB'
                                        : number_format($file->ukuran_file / 1024, 1, ',', '.') . ' KB')
                                    : null;
                                $fileMeta = array_filter([
                                    ucfirst($file->jenis_file ?: ($isLink ? 'tautan' : 'lampiran')),
                                    $isLink ? parse_url($file->link_file ?? '', PHP_URL_HOST) : ($format ?: 'File'),
                                    $fileSize,
                                ]);
                            @endphp
                            <li class="produk-hukum-file">
                                <div class="produk-hukum-file-heading">
                                    <span class="statistics-dashboard__icon produk-hukum-file-icon" data-format="{{ $isLink ? 'link' : Str::lower($format ?? '') }}">
                                        @include('layouts.sidebar-icon', ['icon' => $isLink ? 'link' : 'file', 'iconClass' => 'h-5 w-5'])
                                    </span>
                                    <div>
                                        <h3>{{ $fileName }}</h3>
                                        <p>{{ implode(' · ', $fileMeta) }}</p>
                                    </div>
                                </div>

                                @if ($isLink && filled($file->link_file))
                                    <div class="produk-hukum-file-actions">
                                        <a href="{{ route('produk-hukum.file.download', $file) }}" target="_blank" rel="noopener noreferrer"
                                            class="statistics-dashboard__button statistics-dashboard__button--primary">
                                            @include('layouts.sidebar-icon', ['icon' => 'external-link', 'iconClass' => 'h-4 w-4'])
                                            Buka Tautan
                                        </a>
                                    </div>
                                @elseif (! $isLink && filled($file->path_file))
                                    <div class="produk-hukum-file-actions">
                                        @if ($file->isPreviewable())
                                            <a href="{{ route('produk-hukum.file.preview', $file) }}" target="_blank" rel="noopener noreferrer"
                                                aria-label="Preview {{ $fileName }}" class="statistics-dashboard__button">
                                                @include('layouts.sidebar-icon', ['icon' => 'eye', 'iconClass' => 'h-4 w-4'])
                                                Preview
                                            </a>
                                        @endif
                                        <a href="{{ route('produk-hukum.file.download', $file) }}" aria-label="Download {{ $fileName }}"
                                            class="statistics-dashboard__button statistics-dashboard__button--primary">
                                            @include('layouts.sidebar-icon', ['icon' => 'download', 'iconClass' => 'h-4 w-4'])
                                            Download
                                        </a>
                                    </div>
                                @else
                                    <p class="produk-hukum-file-unavailable">{{ $isLink ? 'Tautan belum tersedia.' : 'File belum tersedia.' }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="produk-hukum-panel-empty">Belum ada dokumen atau tautan.</p>
                @endif
            </section>

            <div class="produk-hukum-reading">
                @foreach ([
                    ['Ringkasan Peraturan', $produkHukum->abstrak, 'Belum ada abstrak untuk produk hukum ini.', 'text'],
                    ['Muatan Substansial', $produkHukum->muatan_substansial, 'Belum ada muatan substansial.', 'list'],
                ] as [$heading, $content, $emptyText, $icon])
                    <section class="statistics-dashboard__surface produk-hukum-panel" aria-labelledby="produk-hukum-reading-{{ $loop->index }}">
                        <header class="produk-hukum-panel-heading">
                            <span class="statistics-dashboard__icon">
                                @include('layouts.sidebar-icon', ['icon' => $icon, 'iconClass' => 'h-5 w-5'])
                            </span>
                            <h2 id="produk-hukum-reading-{{ $loop->index }}">{{ $heading }}</h2>
                        </header>
                        <p @class(['produk-hukum-prose', 'produk-hukum-muted' => ! filled($content)])>{{ filled($content) ? $content : $emptyText }}</p>
                    </section>
                @endforeach

                <section class="statistics-dashboard__surface produk-hukum-panel" aria-labelledby="produk-hukum-metadata-title">
                    <header class="produk-hukum-panel-heading">
                        <span class="statistics-dashboard__icon">
                            @include('layouts.sidebar-icon', ['icon' => 'list', 'iconClass' => 'h-5 w-5'])
                        </span>
                        <h2 id="produk-hukum-metadata-title">Metadata Peraturan</h2>
                    </header>
                    <div class="produk-hukum-metadata">
                        @foreach ($metadataSections as $heading => $fields)
                            <section class="produk-hukum-metadata-group" aria-labelledby="produk-hukum-metadata-{{ $loop->index }}">
                                <h3 id="produk-hukum-metadata-{{ $loop->index }}">{{ $heading }}</h3>
                                <dl>
                                    @foreach ($fields as $field)
                                        <div @class(['produk-hukum-metadata-wide' => $field[2] ?? false])>
                                            <dt>{{ $field[0] }}</dt>
                                            <dd>{{ filled($field[1]) ? $field[1] : '–' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </section>
                        @endforeach
                    </div>
                </section>

                <section class="statistics-dashboard__surface produk-hukum-panel" aria-labelledby="produk-hukum-notes-title">
                    <header class="produk-hukum-panel-heading">
                        <span class="statistics-dashboard__icon">
                            @include('layouts.sidebar-icon', ['icon' => 'document', 'iconClass' => 'h-5 w-5'])
                        </span>
                        <h2 id="produk-hukum-notes-title">Keterangan</h2>
                    </header>
                    <p @class(['produk-hukum-prose', 'produk-hukum-muted' => ! filled($produkHukum->keterangan)])>{{ $produkHukum->keterangan ?: 'Belum ada keterangan tambahan.' }}</p>
                </section>
            </div>

            <aside class="produk-hukum-detail-aside" aria-label="Hubungan dan informasi pencatatan">
                <section class="statistics-dashboard__surface produk-hukum-panel" aria-labelledby="produk-hukum-relations-title">
                    <header class="produk-hukum-panel-heading">
                        <span class="statistics-dashboard__icon">
                            @include('layouts.sidebar-icon', ['icon' => 'link', 'iconClass' => 'h-5 w-5'])
                        </span>
                        <h2 id="produk-hukum-relations-title">Hubungan Peraturan</h2>
                    </header>

                    @if ($produkHukum->relasis->isNotEmpty())
                        <ul class="produk-hukum-relations">
                            @foreach ($produkHukum->relasis as $relation)
                                @php
                                    $related = $relation->produkHukumTerkait;
                                    $canOpenRelated = $related && ($related->sifat_dokumen === 'publik'
                                        || $canViewRahasiaProdukHukum
                                        || in_array((int) $related->id, $approvedAccessIds, true));
                                    $relatedNumber = $related?->nomor_peraturan_keputusan ?: $relation->nomor_produk_hukum_terkait;
                                    $relatedTitle = $related?->judul ?: $relation->judul_terkait;
                                @endphp
                                <li class="produk-hukum-relation">
                                    <x-produk-hukum-badge kind="relation" :value="$relation->jenis_relasi ?: 'terkait'" />
                                    @if ($related && ! $canOpenRelated)
                                        <p class="produk-hukum-related-restricted">
                                            @include('layouts.sidebar-icon', ['icon' => 'lock', 'iconClass' => 'h-4 w-4'])
                                            Peraturan terkait memerlukan persetujuan akses.
                                        </p>
                                    @else
                                        @if (filled($relatedNumber))
                                            <p class="produk-hukum-related-number">{{ $relatedNumber }}</p>
                                        @endif
                                        @if ($canOpenRelated)
                                            <a class="produk-hukum-related-link"
                                                href="{{ route('produk-hukum.show', ['produkHukum' => $related] + $catalogQuery) }}">
                                                <span>{{ $relatedTitle ?: 'Judul belum dicantumkan' }}</span>
                                                @include('layouts.sidebar-icon', ['icon' => 'arrow-right', 'iconClass' => 'h-4 w-4'])
                                            </a>
                                        @else
                                            <p class="produk-hukum-related-title">{{ $relatedTitle ?: 'Judul belum dicantumkan' }}</p>
                                        @endif
                                        @if (filled($relation->keterangan))
                                            <p class="produk-hukum-related-description">{{ $relation->keterangan }}</p>
                                        @endif
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="produk-hukum-panel-empty">Belum ada hubungan dengan produk hukum lain.</p>
                    @endif
                </section>

                <footer class="produk-hukum-audit">
                    @include('layouts.sidebar-icon', ['icon' => 'clock', 'iconClass' => 'h-4 w-4'])
                    <div>
                        <p>Dibuat oleh <strong>{{ $produkHukum->creator?->name ?: 'Pengguna' }}</strong></p>
                        <p>Terakhir diperbarui
                            @if ($produkHukum->updated_at)
                                <time datetime="{{ $produkHukum->updated_at->toIso8601String() }}">{{ $produkHukum->updated_at->locale('id')->translatedFormat('d F Y, H:i') }} WIB</time>
                            @else
                                –
                            @endif
                        </p>
                    </div>
                </footer>
            </aside>
        </div>
    </div>
</x-app-layout>
