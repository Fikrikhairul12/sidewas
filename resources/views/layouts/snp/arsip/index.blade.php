<x-app-layout>
    <div class="snp-archive">
        <header class="archive-heading">
            <h1>Arsip SNP</h1>
            <a href="{{ route('snp.arsip.create') }}" class="archive-btn archive-btn-primary">+ Tambah Arsip SNP</a>
        </header>

        @if (session('success'))
            <p class="archive-notice" role="status">{{ session('success') }}</p>
        @endif

        <form class="archive-card archive-record" method="get" action="{{ route('snp.arsip.index') }}" role="search">
            <div class="archive-field">
                <label for="arsip-keyword" class="archive-field-label">Cari nomor atau perihal surat</label>
                <input id="arsip-keyword" name="keyword" type="search" class="archive-input" value="{{ $keyword }}">
            </div>
            <button type="submit" class="archive-btn archive-btn-soft self-end">Cari</button>
        </form>

        <section class="archive-card" aria-label="Daftar Arsip SNP">
            @forelse ($arsip as $surat)
                <article @class(['archive-record', 'archive-divider' => ! $loop->first])>
                    <div>
                        <h2>{{ $surat->perihal_surat ?: 'Arsip tanpa judul' }}</h2>
                        <p class="archive-muted">
                            {{ $surat->nomor_surat ?: 'Nomor belum diketahui' }}
                            · {{ $surat->tanggal_surat?->format('d/m/Y') ?? 'Tanggal belum diketahui' }}
                            · {{ count($surat->butir) }} butir
                            · {{ $surat->jumlahPutaranTindakLanjut() }} tindak lanjut
                            · {{ \App\Services\SnpButirWorkflow::statusLabel($surat->statusSuratArsip()) }}
                        </p>
                        <div class="archive-badges">
                            <span class="archive-badge archive-tag">{{ \App\Models\SnpArsip::TAG }}</span>
                            <span @class(['archive-badge', 'archive-incomplete' => $surat->belumLengkap(), 'archive-complete' => ! $surat->belumLengkap()])>
                                {{ $surat->belumLengkap() ? 'Riwayat belum lengkap' : 'Riwayat lengkap' }}
                            </span>
                        </div>
                    </div>
                    <a class="archive-btn archive-btn-soft" href="{{ route('snp.arsip.edit', ['arsip' => $surat->uuid]) }}"
                        aria-label="Edit arsip {{ $surat->perihal_surat ?: ($surat->nomor_surat ?: $surat->id) }}">Edit</a>
                </article>
            @empty
                <p class="archive-empty">{{ $keyword ? 'Arsip yang dicari belum ditemukan.' : 'Belum ada arsip SNP.' }}</p>
            @endforelse
        </section>

        {{ $arsip->links() }}
    </div>
</x-app-layout>
