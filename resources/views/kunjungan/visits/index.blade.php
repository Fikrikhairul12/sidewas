<x-kunjungan.layout title="Daftar Kunjungan">
    <x-page-header title="Daftar Kunjungan" description="Cari agenda, lihat status pengajuan dan laporan, atau buka riwayat kunjungan.">
        @can('create', \App\Models\Kunjungan\Visit::class)
            <x-slot:actions>
                <a class="btn btn-primary" href="{{ route('kunjungan.visits.create') }}"><span aria-hidden="true">+</span> Ajukan Kunjungan</a>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @include('kunjungan.visits._filters')
    @include('kunjungan.visits._table', ['tableTitle' => 'Semua Kunjungan'])
</x-kunjungan.layout>
