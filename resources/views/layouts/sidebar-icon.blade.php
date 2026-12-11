<svg class="{{ $iconClass ?? 'sidewas-sidebar-icon' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor"
    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($icon)
        @case('document')
            <path d="M14 3H7.5A2.5 2.5 0 0 0 5 5.5v13A2.5 2.5 0 0 0 7.5 21h9A2.5 2.5 0 0 0 19 18.5V8L14 3Z" />
            <path d="M14 3v5h5M8.5 12h5M8.5 15.5h3" />
            <path d="M14.2 17.2l3.4-3.4a1.1 1.1 0 0 1 1.6 1.6l-3.4 3.4-2 .6.4-2.2Z" />
            @break
        @case('statistics')
            <path d="M4 4v16h16M7 15l4-4 3 2 5-6" />
            @break
        @case('users')
            <path d="M3.5 20v-1.5A4.5 4.5 0 0 1 8 14h4a4.5 4.5 0 0 1 4.5 4.5V20M17.5 14a4 4 0 0 1 3 4v2" />
            <circle cx="10" cy="7.5" r="3.5" /><path d="M16 4.1a3.5 3.5 0 0 1 0 6.8" />
            @break
        @case('building')
            <path d="M3 21h18M5 21V4h10v17m0-12h4v12M8.5 8h3m-3 4h3m-3 4h3" />
            @break
        @case('cluster')
            <rect x="9" y="3" width="6" height="5" rx="1" /><rect x="3" y="16" width="6" height="5" rx="1" />
            <rect x="15" y="16" width="6" height="5" rx="1" /><path d="M12 8v4m-6 4v-4h12v4" />
            @break
        @case('submission')
            <path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6M13 3v5h5l-5-5ZM18 8v2M8 11h3m-3 4h2m4 3h7m-3.5-3.5v7" />
            @break
        @case('chevron')
            <path d="m6 9 6 6 6-6" />
            @break
        @case('refresh')
            <path d="M20 7v5h-5M4 17v-5h5M5 9a7.5 7.5 0 0 1 13-3l2 3m-16 6 2 3a7.5 7.5 0 0 0 13-3" />
            @break
        @case('filter')
            <path d="M4 5h16l-6 7v5l-4 2v-7L4 5Z" />
            @break
        @case('clock')
            <circle cx="12" cy="12" r="8" /><path d="M12 8v4l3 2" />
            @break
        @case('calendar')
            <rect x="3.5" y="5.5" width="17" height="15" rx="2.5" />
            <path d="M8 3.5v4m8-4v4M3.5 10h17" />
            @break
        @case('check')
            <circle cx="12" cy="12" r="8" /><path d="m8.8 12 2.1 2.1 4.4-4.4" />
            @break
        @case('bell')
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" />
            @break
        @case('close')
            <path d="m6 6 12 12M18 6 6 18" />
            @break
    @endswitch
</svg>
