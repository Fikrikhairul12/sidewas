@props([
    'paginator', 'action', 'grouped' => true, 'enhanced' => false, 'filterFields' => null,
    'pageByLetter' => true, 'emptyMessage' => null, 'pageSizes' => \App\Services\SnpSuratIndex::PAGE_SIZES,
    'showRange' => false, 'showLoadingRows' => false,
])

@if ($grouped)
    @php
        $workflowToolbar = isset($filters);
        $entryLabel = $pageByLetter ? 'surat' : 'butir';
        $activeFilters = $workflowToolbar && collect(request()->query())
            ->except([$paginator->getPageName(), 'per_page'])
            ->contains(fn ($value) => filled($value));
        $emptyList = $activeFilters || $emptyMessage === null ? "Tidak ada {$entryLabel} yang sesuai." : $emptyMessage;
        $filterCount = $enhanced ? collect(request()->only($filterFields ?? [
            'status', 'keterlambatan', 'direktorat_id', 'unit_kerja_utama_id', 'unit_kerja_pendukung_id',
            'komite_id', 'cluster_id', 'sub_cluster_id', 'tanggal_mulai', 'tanggal_selesai',
        ]))->filter(fn ($value): bool => filled($value))->count() : 0;
    @endphp
    <div class="min-w-0 space-y-3" data-snp-surat-list
        @if ($enhanced)
            x-data="snpSuratList(@js(request()->user()->id))"
            @toggle.capture="if ($event.target.matches('details[data-snp-surat]')) syncCards()"
            @snp-surat-submitting.window="rememberView()"
            @submit="if (!$event.defaultPrevented && (!@js($showLoadingRows) || $event.target.method === 'get')) loading = true"
            @click="startLinkNavigation($event)"
            @pageshow.window="loading = false"
        @endif>
        @if ($enhanced)
            <p x-show="restoredSuccess" x-cloak role="status" class="snp-workflow-notice snp-workflow-notice--success"
                x-text="restoredSuccess"></p>
        @endif
        @if ($workflowToolbar)
        <div class="snp-workflow-toolbar" x-data="{ filtersOpen: false }" data-snp-workflow-toolbar>
        @endif
            <div @class([
                'snp-workflow-toolbar__controls' => $workflowToolbar,
                'snp-workflow-toolbar__controls--without-size' => $workflowToolbar && ! $pageByLetter,
                'flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-blue-100 bg-white px-4 py-4 shadow-sm sm:px-5' => ! $workflowToolbar,
            ])>
                <form method="GET" action="{{ $action }}" @class(['snp-workflow-toolbar__search' => $workflowToolbar, 'w-full min-w-0 sm:w-auto sm:max-w-xl sm:flex-1' => ! $workflowToolbar])>
                    @foreach (\Illuminate\Support\Arr::except(request()->query(), [$paginator->getPageName(), 'per_page', 'keyword']) as $name => $value)
                        @if (is_scalar($value))
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    @if ($pageByLetter)
                        <input type="hidden" name="per_page" value="{{ $paginator->perPage() }}">
                    @endif
                    <label for="snp-surat-search" @class(['sr-only' => $workflowToolbar, 'mb-1.5 block text-sm font-semibold text-slate-700' => ! $workflowToolbar])>{{ $pageByLetter ? 'Cari surat' : 'Cari surat atau butir' }}</label>
                    <div class="flex gap-2">
                        @if ($workflowToolbar)
                            <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 4.5 4.5" stroke-linecap="round" />
                            </svg>
                        @endif
                        <input id="snp-surat-search" name="keyword" type="search" data-snp-surat-search
                            value="{{ request()->query('keyword') }}"
                            placeholder="{{ $pageByLetter ? 'Nomor atau perihal surat' : 'Nomor surat atau isi butir' }}"
                            class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                        <button type="submit" @class(['snp-workflow-button snp-workflow-button--primary' => $workflowToolbar, 'rounded-xl bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800' => ! $workflowToolbar])>Cari</button>
                    </div>
                </form>
                @if ($workflowToolbar)
                    <button type="button" class="snp-workflow-button" @click="filtersOpen = !filtersOpen"
                        aria-controls="snp-workflow-filters" aria-expanded="false" :aria-expanded="filtersOpen" data-snp-workflow-filter>
                        <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M4 6h16M7 12h10m-7 6h4" stroke-linecap="round" />
                        </svg>
                        @if ($enhanced)
                            Filter Lanjutan{{ $filterCount ? ' · '.$filterCount.' aktif' : '' }}
                        @else
                            Filter
                        @endif
                    </button>
                @endif
                @if ($pageByLetter)
                    <x-pagination-size :paginator="$paginator" :options="$pageSizes"
                        :action="$action" label="Surat per halaman" />
                @endif
            </div>
            @if ($workflowToolbar)
                <div id="snp-workflow-filters" x-show="filtersOpen" class="snp-workflow-toolbar__panel" style="display: none;">
                    {{ $filters }}
                </div>
                <div class="snp-workflow-toolbar__meta">
                    <p @if ($enhanced) role="status" @endif>
                        <strong data-snp-surat-total>{{ $paginator->total() }}</strong> {{ $entryLabel }}{{ $activeFilters ? ' sesuai filter' : '' }}
                        @if ($enhanced)
                            <span x-show="loading" x-cloak> · Memuat daftar…</span>
                        @endif
                    </p>
                    @if ($activeFilters)
                        <a href="{{ $pageByLetter ? url()->query($action, ['per_page' => $paginator->perPage()]) : $action }}"
                            @if ($enhanced) data-snp-surat-reset @endif>Reset pencarian dan filter</a>
                    @endif
                    @if ($enhanced && $paginator->isNotEmpty())
                        <div class="snp-surat-list__accordion-actions" x-cloak role="group" aria-label="Buka atau tutup surat pada halaman ini">
                            <button type="button" data-snp-open-all class="snp-workflow-button" @click="setAll(true)"
                                :disabled="openCount === cardCount">Buka Semua</button>
                            <button type="button" data-snp-close-all class="snp-workflow-button" @click="setAll(false)"
                                :disabled="openCount === 0">Tutup Semua</button>
                        </div>
                    @endif
                </div>
                @isset($activeFilterChips)
                    {{ $activeFilterChips }}
                @endisset
        </div>
        @endif

        @if ($enhanced && $showLoadingRows)
            <div x-show="loading" x-cloak class="space-y-3" data-snp-surat-loading aria-hidden="true">
                @for ($index = 0; $index < min(5, $paginator->perPage()); $index++)
                    <div class="snp-surat-skeleton snp-surat-card">
                        <span></span>
                        <span><i></i><i></i></span>
                        <span></span>
                    </div>
                @endfor
            </div>
            <div x-show="!loading" class="min-w-0" aria-busy="false" :aria-busy="loading">
        @endif

        @if ($paginator->isEmpty())
            @if ($workflowToolbar)
                <div class="snp-workflow-empty">
                    @include('layouts.sidebar-icon', ['icon' => 'document', 'iconClass' => 'h-6 w-6'])
                    <p class="font-semibold">{{ $emptyList }}</p>
                    @if ($activeFilters)<div>Coba ganti kata kunci atau reset filter.</div>@endif
                </div>
            @else
                <p class="rounded-2xl border border-blue-100 bg-white px-5 py-10 text-center text-sm text-slate-500">{{ $emptyList }}</p>
            @endif
        @else
            {{ $slot }}
        @endif

        @if ($enhanced && $showLoadingRows)
            </div>
        @endif

        @if ($paginator->hasPages() || $showRange && $paginator->isNotEmpty())
            <div @class(['snp-surat-pagination flex flex-wrap items-center justify-between gap-3', 'snp-workflow-pagination' => $workflowToolbar, 'px-1 py-2' => ! $workflowToolbar])>
                <p class="text-sm text-slate-600">{{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }} {{ $entryLabel }}</p>
                @include('layouts.partials.compact-pagination', ['paginator' => $paginator, 'workflowNavigation' => $workflowToolbar])
            </div>
        @endif
    </div>
@else
    {{ $slot }}
@endif
