@php
    $headings = ['direktorat' => 'Direktorat', 'unit' => 'Unit kerja PIC'];
    $colors = ['proses' => 'var(--snp-pic)'];
    $labels = ['proses' => 'Proses'];
@endphp

<section class="snp-card snp-recap snp-anchor" id="pic" aria-labelledby="snp-recap-pic" data-snp-reveal>
    <div class="snp-recap-heading">
        <div class="snp-recap-title">
            <span class="snp-heading-icon">@include('layouts.sidebar-icon', ['icon' => 'building', 'iconClass' => 'h-5 w-5'])</span>
            <div>
                <h2 id="snp-recap-pic">Butir SNP dalam Proses per Direktorat dan Unit PIC</h2>
                <p class="snp-muted">{{ $number($openTotal) }} butir dalam proses. Pilih penanggung jawab untuk melihat daftar surat.</p>
            </div>
        </div>
    </div>
    <div class="snp-pic-grid">
        @foreach ($picGroups as $group => $rows)
            @php($maxPic = max(1, $rows[0]['total'] ?? 0))
            <div>
                <h3>{{ $headings[$group] }}</h3>
                @if ($rows === [])
                    <p class="snp-empty">Belum ada penugasan PIC untuk butir yang sedang diproses.</p>
                @else
                    <ol class="snp-rank-list snp-pic-list">
                        @foreach ($rows as $row)
                            @php($url = route('snp.dashboard.detail', array_filter(['periode_dewas' => $period]) + ['tampilan' => 'proses', $group.'_id' => $row['id']]))
                            <li class="snp-ranked" style="--row-delay: {{ min($loop->index, 9) * 35 }}ms">
                                <a href="{{ $url }}" class="snp-rank-row" data-snp-letters="{{ $group }}-{{ $row['id'] }}" data-group-label="{{ $row['label'] }}">
                                    <span class="snp-rank-number">{{ $loop->iteration }}</span>
                                    <span class="snp-rank-main">
                                        <strong>{{ $row['label'] }}</strong>
                                        @include('layouts.snp.dashboard-rank-bar', ['width' => 100 * $row['total'] / $maxPic, 'parts' => ['proses' => $row['total']]])
                                    </span>
                                    <span class="snp-rank-count"><strong>{{ $number($row['total']) }}</strong><small>butir</small></span>
                                    <span class="snp-rank-arrow" aria-hidden="true">›</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        @endforeach
    </div>
</section>
