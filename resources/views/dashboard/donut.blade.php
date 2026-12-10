@php
    $offset = 0;
    $segments = [];
    $shares = [];
    if ($donutTotal > 0) {
        foreach ($distribution as $status => $config) {
            $count = $donutCounts[$status] ?? 0;
            if ($count > 0) {
                $share = $count / $donutTotal;
                $shares[$status] = ['color' => $config['color'], 'share' => $share];
                $end = $offset + $share;
                $segments[] = $config['color'].' '.$offset.'turn '.$end.'turn';
                $offset = $end;
            }
        }
    }
@endphp

<div @class(['statistics-dashboard__donut', 'statistics-dashboard__donut--hero' => $hero])
    data-statistics-donut="{{ $donutKey }}" data-statistics-segments="{{ \Illuminate\Support\Js::encode($shares) }}"
    @if ($segments !== []) style="--donut-fill: conic-gradient({{ implode(', ', $segments) }})" @endif>
    <div class="statistics-dashboard__donut-center">
        @if ($donutProgress !== null)
            <strong>@include('dashboard.number', ['counter' => "$donutKey:percent", 'value' => $donutProgress, 'precision' => 1])</strong>
            <span>selesai</span>
        @else
            <span>Belum ada data</span>
        @endif
    </div>
</div>
