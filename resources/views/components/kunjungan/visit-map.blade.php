@props(['markers', 'preview' => false])

<section class="card map-card" aria-labelledby="visit-map-title" data-map-panel>
    <div class="map-heading section-heading">
        <div>
            <h2 id="visit-map-title">{{ $preview ? 'Sebaran Kunjungan' : 'Peta Unit Kerja' }}</h2>
            <p>Pilih provinsi atau titik lokasi untuk melihat unit kerja dan riwayatnya.</p>
        </div>
        @if ($preview)
            <a class="btn btn-light btn-sm" href="{{ route('kunjungan.map') }}">Buka Peta <span aria-hidden="true">&rarr;</span></a>
        @else
            <div class="segmented map-mode" role="group" aria-label="Tampilan peta">
                <button type="button" data-map-mode="visits" aria-pressed="true">Peta kunjungan</button>
                <button type="button" data-map-mode="network" aria-pressed="false">Jaringan unit</button>
            </div>
        @endif
    </div>

    <div class="map-layout">
        <div id="visit-map" class="map-canvas" role="region" aria-label="Peta sebaran unit kerja di Indonesia"
            data-markers="{{ $markers->toJson() }}" data-tile-url="{{ config('services.map_tile_url') }}"></div>
        <div class="map-index">
            <button type="button" class="text-link map-reset" data-map-reset hidden>&larr; Semua provinsi</button>
            <h3 data-map-list-title>Per provinsi</h3>
            <p data-map-summary aria-live="polite"></p>
            <div class="map-index-list" data-map-list></div>
        </div>
    </div>

    <div class="map-legend" aria-label="Legenda peta">
        <span><i class="legend-dot visited" aria-hidden="true"></i>Ada riwayat kunjungan</span>
        <span><i class="legend-dot upcoming" aria-hidden="true"></i>Ada kunjungan mendatang</span>
        @unless ($preview)
            <span><i class="legend-dot" aria-hidden="true"></i>Belum ada riwayat</span>
        @endunless
    </div>
</section>
