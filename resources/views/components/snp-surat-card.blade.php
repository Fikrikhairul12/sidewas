@props([
    'group', 'open' => false, 'showDocument' => false, 'workflow' => false,
    'number' => null, 'cardKey' => null, 'showStatus' => true, 'searchButir' => true, 'deferred' => false,
])

@if ($record = $group['record'])
    @php
        $hasProgress = isset($progress);
    @endphp
    <details {{ $attributes->class('snp-surat-card group min-w-0 overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm') }}
        data-snp-surat="{{ $cardKey ?? $record->id_snp }}"
        @if ($deferred) data-snp-surat-detail="{{ $record->id }}" @endif
        @if ($searchButir) x-data="snpSuratCard()" @endif @if ($open) open @endif>
        <summary @class([
            'flex cursor-pointer list-none items-start gap-3 px-4 py-4 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 group-open:bg-blue-50/50 sm:items-center sm:px-5',
            'snp-surat-card__heading' => $hasProgress,
        ])
            @if ($deferred)
                @mouseenter="prefetchSuratDetails($el.parentElement)" @mouseleave="cancelSuratDetailsPrefetch()"
                @focus="$el.matches(':focus-visible') && prefetchSuratDetails($el.parentElement)" @blur="cancelSuratDetailsPrefetch()"
            @endif>
            <span @class(['hidden h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-700 sm:grid', 'snp-surat-card__icon' => $workflow]) aria-hidden="true">
                @include('layouts.sidebar-icon', ['icon' => 'document', 'iconClass' => 'h-5 w-5'])
            </span>
            <span @class(['min-w-0 flex-1 break-words', 'snp-surat-card__info' => $hasProgress])>
                <span @class(['block font-bold text-blue-800', 'snp-surat-card__number' => $workflow])>{{ $number ?? ($record->nomor_surat ?: $record->id_snp) }}</span>
                @if (filled($record->perihal_surat))
                    <span @class(['mt-0.5 block text-sm text-slate-700', 'font-medium' => $hasProgress])>{{ $record->perihal_surat }}</span>
                @endif
                <span @class(['mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500', 'snp-surat-card__meta' => $workflow])>
                    @if ($record->tanggal_surat)<span>{{ $record->tanggal_surat->format('d/m/Y') }}</span>@endif
                    @if ($showStatus && $record->status)
                        <span @if ($workflow && ! $hasProgress) class="snp-workflow-badge" data-status="{{ $record->status }}" @endif>{{ $record->statusLabel() }}</span>
                    @endif
                </span>
            </span>
            <span @class(['flex shrink-0 items-center gap-2', 'snp-surat-card__end' => $hasProgress])>
                @if ($hasProgress)
                    {{ $progress }}
                @else
                    <span @class(['whitespace-nowrap rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-800', 'snp-surat-card__count' => $workflow])>{{ $group['butirCount'] }} butir</span>
                @endif
                <svg @class(['h-4 w-4 shrink-0 text-slate-500 transition-transform group-open:rotate-180', 'snp-surat-card__chevron' => $hasProgress]) viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="m5 8 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </span>
        </summary>

        <div @class(['min-w-0 border-t border-blue-100', 'snp-surat-card__body' => $workflow])>
            @if ($showDocument && $record->dokumen)
                <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                    <a href="{{ route('snp.perekaman.dokumen', $record) }}" class="text-sm font-semibold text-blue-700 hover:underline">Download Dokumen Surat</a>
                </div>
            @endif
            @if ($searchButir && $group['butirCount'] > 1)
                <div @class(['border-b border-slate-100 px-4 py-3 sm:px-5', 'snp-surat-card__search' => $workflow])>
                    <label class="flex max-w-sm flex-col gap-1.5 text-sm font-semibold text-slate-700">
                        Cari butir di surat ini
                        <input type="search" x-model="butirKeyword" data-snp-butir-filter placeholder="ID atau isi butir"
                            @if ($deferred) disabled :disabled="suratDetails[@js((string) $record->id)]?.state !== 'ready'" @endif
                            class="min-w-0 rounded-xl border-slate-300 text-sm font-normal focus:border-blue-500 focus:ring-blue-500">
                    </label>
                </div>
            @endif

            @if ($deferred)
                <p class="px-4 py-5 text-sm text-slate-500 sm:px-5" x-cloak role="status"
                    x-show="suratDetails[@js((string) $record->id)]?.state === 'loading'">Memuat rincian surat…</p>
                <div class="px-4 py-5 text-sm text-slate-700 sm:px-5" x-cloak role="alert"
                    x-show="suratDetails[@js((string) $record->id)]?.state === 'error'">
                    <p>Rincian surat gagal dimuat.</p>
                    <button type="button" class="snp-workflow-button mt-2"
                        @click="loadSuratDetails([$el.closest('details')])">Coba lagi</button>
                </div>
                <div x-html="suratDetails[@js((string) $record->id)]?.html ?? ''"
                    :aria-busy="suratDetails[@js((string) $record->id)]?.state === 'loading'"></div>
                <noscript>
                    <a class="block px-4 py-5 text-sm font-semibold text-blue-700 underline sm:px-5"
                        href="{{ request()->fullUrlWithQuery(['keyword' => $record->nomor_surat ?: $record->id_snp, 'page' => 1]) }}">Buka rincian surat</a>
                </noscript>
            @else
                {{ $slot }}
            @endif

            @if ($searchButir)
                <p class="px-4 py-5 text-sm text-slate-500 sm:px-5" role="status" style="display: none;"
                    x-show="@if ($deferred) suratDetails[@js((string) $record->id)]?.state === 'ready' && @endif noMatchingButir">
                    Butir tidak ditemukan di surat ini.
                </p>
            @endif
        </div>
    </details>
@else
    {{ $slot }}
@endif
