<x-kunjungan.layout title="Ajukan Kunjungan">
    <x-page-header title="Ajukan Rencana Kunjungan" description="Lengkapi agenda, jadwal, lokasi tujuan, dan peserta sebelum mengirim rencana kepada moderator." />

    <form class="visit-form" method="POST" action="{{ route('kunjungan.visits.store') }}">
        @csrf
        @include('kunjungan.visits._form')
        <div class="form-actions">
            <a class="btn btn-light" href="{{ route('kunjungan.visits.index') }}">Batal</a>
            <button class="btn btn-primary" type="submit">Ajukan Kunjungan <span aria-hidden="true">&rarr;</span></button>
        </div>
    </form>
</x-kunjungan.layout>
