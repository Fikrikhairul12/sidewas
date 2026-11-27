<x-kunjungan.layout title="Peta Kunjungan">
    <x-page-header title="Peta Kunjungan" description="Telusuri sebaran kunjungan dan jaringan unit kerja di seluruh Indonesia.">
        <x-slot:actions>
            <a class="btn btn-light" href="{{ route('kunjungan.visits.index') }}">Buka Daftar</a>
        </x-slot:actions>
    </x-page-header>

    <x-kunjungan.visit-map :markers="$markers" />

    @php
        $sectionMeta = [
            'upcoming' => ['Kunjungan Mendatang', 'Rencana yang sudah disetujui.', 'APPROVED'],
            'ongoing' => ['Sedang Berlangsung', 'Agenda pada jadwal pelaksanaan.', 'ONGOING'],
            'waiting' => ['Menunggu Penyelesaian Laporan', 'Kunjungan yang masih dalam tahap pelaporan.', 'WAITING_REPORT'],
            'completed' => ['Kunjungan Selesai', 'Kunjungan yang sudah selesai diproses.', 'COMPLETED'],
        ];
    @endphp
    <div class="map-sections">
        @foreach ($sectionMeta as $key => [$title, $description, $status])
            <section class="card section-card">
                <div class="section-heading">
                    <div>
                        <h2>{{ $title }}</h2>
                        <p>{{ $description }}</p>
                    </div>
                    <a class="text-link" href="{{ route('kunjungan.visits.index', ['status' => $status]) }}">Lihat Semua</a>
                </div>
                <div class="visit-mini-list">
                    @forelse ($sections[$key] as $visit)
                        <x-visit-card :visit="$visit" />
                    @empty
                        <p class="quiet-empty">Belum ada kunjungan dengan status ini.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</x-kunjungan.layout>
