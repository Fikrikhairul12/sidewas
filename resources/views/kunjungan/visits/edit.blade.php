<x-kunjungan.layout title="Edit Kunjungan">
    <x-page-header :eyebrow="$visit->visit_number" title="Edit Rencana Kunjungan" description="Perbarui informasi agenda, jadwal, lokasi, dan peserta." />

    @if ($visit->status === \App\Enums\VisitStatus::REJECTED)
        @php($rejectionNotes = $visit->approvals()->latest('round')->first()?->notes)
        @if ($rejectionNotes)
            <div class="workspace-notice error">
                <strong>Alasan penolakan terakhir</strong>
                <p>{{ $rejectionNotes }}</p>
            </div>
        @endif
    @endif

    <form class="visit-form" method="POST" action="{{ route('kunjungan.visits.update', $visit) }}">
        @csrf
        @method('PUT')
        @include('kunjungan.visits._form')
        <div class="form-actions">
            <a class="btn btn-light" href="{{ route('kunjungan.visits.show', $visit) }}">Batal</a>
            <button class="btn btn-primary" type="submit">Simpan Perubahan</button>
        </div>
    </form>
</x-kunjungan.layout>
