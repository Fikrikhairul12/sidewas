@php
    $offset = 0;
    $segments = [];
    if ($donutTotal > 0) {
        foreach ($distribution as $status => $config) {
            $count = $donutCounts[$status] ?? 0;
            if ($count > 0) {
                $end = $offset + $count / $donutTotal;
                $segments[] = $config['color'].' '.$offset.'turn '.$end.'turn';
                $offset = $end;
            }
        }
    }
@endphp

<div @class(['statistics-dashboard__donut', 'statistics-dashboard__donut--hero' => $hero])
    @if ($segments !== []) style="--donut-fill: conic-gradient({{ implode(', ', $segments) }})" @endif>
    <div class="statistics-dashboard__donut-center">
        @if ($donutProgress !== null)
            <strong>{{ $percent($donutProgress) }}</strong>
            <span>selesai</span>
        @else
            <span>Belum ada data</span>
        @endif
    </div>
</div>
