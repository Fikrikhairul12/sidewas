@props(['title' => 'Belum ada data kunjungan.', 'description' => null])

<div class="empty-state">
    <span class="empty-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
            <rect x="4" y="6" width="16" height="14" rx="2"/><path d="M8 4v4m8-4v4M4 11h16m-10 4h4"/>
        </svg>
    </span>
    <p><strong>{{ $title }}</strong></p>
    @if ($description)
        <p>{{ $description }}</p>
    @endif
</div>
