@props(['paginator', 'action', 'grouped' => true, 'tanggapan' => false])

@if ($grouped)
    @php
        $workflowToolbar = isset($filters);
        $activeFilters = $workflowToolbar && collect(request()->query())
            ->except([$paginator->getPageName(), 'per_page'])
            ->contains(fn ($value) => filled($value));
        $filterCount = $tanggapan ? collect(request()->only([
            'status', 'keterlambatan', 'direktorat_id', 'unit_kerja_utama_id', 'unit_kerja_pendukung_id',
            'komite_id', 'cluster_id', 'sub_cluster_id', 'tanggal_mulai', 'tanggal_selesai',
        ]))->filter(fn ($value): bool => filled($value))->count() : 0;
    @endphp
    <div class="min-w-0 space-y-3" data-snp-surat-list
        @if ($tanggapan)
            x-data="snpTanggapanList(@js(request()->user()->id))"
            @toggle.capture="if ($event.target.matches('details[data-snp-surat]')) syncCards()"
            @snp-tanggapan-submitting.window="rememberView()"
            @submit="loading = true"
            @click="startLinkNavigation($event)"
            @pageshow.window="loading = false"
        @endif>
        @if ($tanggapan)
            <p x-show="restoredSuccess" x-cloak role="status" class="snp-tanggapan__notice snp-tanggapan__notice--success"
                x-text="restoredSuccess"></p>
        @endif
        @if ($workflowToolbar)
        <div class="snp-workflow-toolbar" x-data="{ filtersOpen: false }" data-snp-workflow-toolbar>
        @endif
            <div @class(['snp-workflow-toolbar__controls' => $workflowToolbar, 'flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-blue-100 bg-white px-4 py-4 shadow-sm sm:px-5' => ! $workflowToolbar])>
                <form method="GET" action="{{ $action }}" @class(['snp-workflow-toolbar__search' => $workflowToolbar, 'w-full min-w-0 sm:w-auto sm:max-w-xl sm:flex-1' => ! $workflowToolbar])>
                    @foreach (\Illuminate\Support\Arr::except(request()->query(), [$paginator->getPageName(), 'per_page', 'keyword']) as $name => $value)
                        @if (is_scalar($value))
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <input type="hidden" name="per_page" value="{{ $paginator->perPage() }}">
                    <label for="snp-surat-search" @class(['sr-only' => $workflowToolbar, 'mb-1.5 block text-sm font-semibold text-slate-700' => ! $workflowToolbar])>Cari surat</label>
                    <div class="flex gap-2">
                        @if ($workflowToolbar)
                            <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 4.5 4.5" stroke-linecap="round" />
                            </svg>
                        @endif
                        <input id="snp-surat-search" name="keyword" type="search" data-snp-surat-search
                            value="{{ request()->query('keyword') }}" placeholder="Nomor atau perihal surat"
                            class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                        <button type="submit" @class(['snp-workflow-button snp-workflow-button--primary' => $workflowToolbar, 'rounded-xl bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800' => ! $workflowToolbar])>Cari</button>
                    </div>
                </form>
                @if ($workflowToolbar)
                    <button type="button" class="snp-workflow-button" @click="filtersOpen = !filtersOpen"
                        aria-controls="snp-workflow-filters" :aria-expanded="filtersOpen" data-snp-workflow-filter>
                        <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M4 6h16M7 12h10m-7 6h4" stroke-linecap="round" />
                        </svg>
                        @if ($tanggapan)
                            Filter Lanjutan{{ $filterCount ? ' · '.$filterCount.' aktif' : '' }}
                        @else
                            Filter
                        @endif
                    </button>
                @endif
                <x-pagination-size :paginator="$paginator" :options="\App\Services\SnpSuratIndex::PAGE_SIZES"
                    :action="$action" label="Surat per halaman" />
            </div>
            @if ($workflowToolbar)
                <div id="snp-workflow-filters" x-show="filtersOpen" class="snp-workflow-toolbar__panel" style="display: none;">
                    {{ $filters }}
                </div>
                <div class="snp-workflow-toolbar__meta">
                    <p @if ($tanggapan) role="status" @endif>
                        <strong data-snp-surat-total>{{ $paginator->total() }}</strong> surat{{ $activeFilters ? ' sesuai filter' : '' }}
                        @if ($tanggapan)
                            <span x-show="loading" x-cloak data-snp-tanggapan-loading> · Memuat daftar…</span>
                        @endif
                    </p>
                    @if ($activeFilters)
                        <a href="{{ url()->query($action, ['per_page' => $paginator->perPage()]) }}"
                            @if ($tanggapan) data-snp-tanggapan-reset @endif>Reset pencarian dan filter</a>
                    @endif
                    @if ($tanggapan && $paginator->isNotEmpty())
                        <div class="snp-tanggapan__accordion-actions" x-cloak role="group" aria-label="Buka atau tutup surat pada halaman ini">
                            <button type="button" data-snp-open-all class="snp-workflow-button" @click="setAll(true)"
                                :disabled="openCount === cardCount">Buka Semua</button>
                            <button type="button" data-snp-close-all class="snp-workflow-button" @click="setAll(false)"
                                :disabled="openCount === 0">Tutup Semua</button>
                        </div>
                    @endif
                </div>
        </div>
        @endif

        @if ($paginator->isEmpty())
            @if ($workflowToolbar)
                <div class="snp-workflow-empty">
                    @include('layouts.sidebar-icon', ['icon' => 'document', 'iconClass' => 'h-6 w-6'])
                    <p class="font-semibold">Tidak ada surat yang sesuai.</p>
                    @if ($activeFilters)<div>Coba ganti kata kunci atau reset filter.</div>@endif
                </div>
            @else
                <p class="rounded-2xl border border-blue-100 bg-white px-5 py-10 text-center text-sm text-slate-500">Tidak ada surat yang sesuai.</p>
            @endif
        @else
            {{ $slot }}
        @endif

        @if ($paginator->hasPages())
            <div @class(['snp-surat-pagination flex flex-wrap items-center justify-between gap-3', 'snp-workflow-pagination' => $workflowToolbar, 'px-1 py-2' => ! $workflowToolbar])>
                <p class="text-sm text-slate-600">{{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }} surat</p>
                @include('layouts.partials.compact-pagination', ['paginator' => $paginator, 'workflowNavigation' => $workflowToolbar])
            </div>
        @endif
    </div>
@else
    {{ $slot }}
@endif
