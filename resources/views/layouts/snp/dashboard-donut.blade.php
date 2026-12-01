@php
    $donutTotal = $items($row);
    $offset = 0;
    $segments = [];
    foreach ($states as $status => $label) {
        $end = $offset + $row[$status] / max(1, $donutTotal);
        $segments[] = "var(--snp-{$status}) {$offset}turn {$end}turn";
        $offset = $end;
    }
@endphp
<div class="snp-donut {{ $class ?? '' }}" style="--donut: {{ $donutTotal ? 'conic-gradient('.implode(', ', $segments).')' : 'var(--line-soft)' }}">
    <div><strong>{{ (int) round($row['selesai'] / max(1, $donutTotal) * 100) }}%</strong><span>selesai</span></div>
</div>
