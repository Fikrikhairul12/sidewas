<section aria-labelledby="aktivitas-terbaru-heading" class="statistics-dashboard__surface statistics-dashboard__activity" data-statistics-reveal>
    <header class="statistics-dashboard__chart-heading" data-statistics-trigger>
        <div>
            <h2 id="aktivitas-terbaru-heading">Aktivitas Terbaru</h2>
            <p>Aktivitas terakhir sesuai modul yang dipilih.</p>
        </div>
    </header>

    @if ($recentActivities->isEmpty())
        <p class="statistics-dashboard__empty">Belum ada aktivitas terbaru.</p>
    @else
        <ol class="statistics-dashboard__timeline">
            @foreach ($recentActivities as $activity)
                @php $snpDescription = $snpActivityDescriptions[$activity->id] ?? null; @endphp
                <li data-statistics-activity="{{ $activity->id }}">
                    <div class="statistics-dashboard__activity-meta">
                        <span class="statistics-dashboard__module-badge">{{ $allowedTypes->get($activity->type_code) }}</span>
                        @if (in_array($activity->table_name, ['tb_cluster', 'tb_sub_cluster', 'tb_unit_kerja', 'tb_direktorat', 'tb_komite'], true))
                            <span>Master data</span>
                        @endif
                        @if ($activity->created_at)
                            <time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d/m/Y H:i') }}</time>
                        @endif
                    </div>
                    <div class="statistics-dashboard__activity-description">
                        <p>{{ $snpDescription ?? ($activity->description ?: str($activity->action ?? 'Aktivitas')->replace('_', ' ')->title()) }}</p>
                        @if ($snpDescription === null && $activity->user?->name)
                            <small>Oleh {{ $activity->user->name }}</small>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>
