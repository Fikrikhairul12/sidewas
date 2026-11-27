@props(['visit'])

<a href="{{ route('kunjungan.visits.show', $visit) }}" class="visit-mini">
    <time class="visit-mini-date" datetime="{{ $visit->start_at->toDateString() }}">
        <strong>{{ $visit->start_at->day }}</strong>
        <span>{{ $visit->start_at->translatedFormat('M') }}</span>
    </time>
    <div class="visit-mini-copy">
        <h3>{{ $visit->title }}</h3>
        <p>{{ $visit->destination_list->first()?->nama_unit_kerja }}{{ $visit->destination_list->count() > 1 ? ' +'.($visit->destination_list->count() - 1).' lokasi' : '' }}</p>
    </div>
    <x-status-badge :status="$visit->status" />
</a>
