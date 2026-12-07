@props(['paginator', 'action', 'grouped' => true])

@if ($grouped)
    <div class="min-w-0 space-y-3" data-snp-surat-list>
        <div class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-blue-100 bg-white px-4 py-4 shadow-sm sm:px-5">
            <form method="GET" action="{{ $action }}" class="w-full min-w-0 sm:w-auto sm:max-w-xl sm:flex-1">
                @foreach (\Illuminate\Support\Arr::except(request()->query(), [$paginator->getPageName(), 'per_page', 'keyword']) as $name => $value)
                    @if (is_scalar($value))
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endforeach
                <input type="hidden" name="per_page" value="{{ $paginator->perPage() }}">
                <label for="snp-surat-search" class="mb-1.5 block text-sm font-semibold text-slate-700">Cari surat</label>
                <div class="flex gap-2">
                    <input id="snp-surat-search" name="keyword" type="search" data-snp-surat-search
                        value="{{ request()->query('keyword') }}" placeholder="Nomor atau perihal surat"
                        class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                    <button type="submit" class="rounded-xl bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Cari</button>
                </div>
            </form>
            <x-pagination-size :paginator="$paginator" :options="\App\Services\SnpSuratIndex::PAGE_SIZES"
                :action="$action" label="Surat per halaman" />
        </div>

        @if ($paginator->isEmpty())
            <p class="rounded-2xl border border-blue-100 bg-white px-5 py-10 text-center text-sm text-slate-500">Tidak ada surat yang sesuai.</p>
        @else
            {{ $slot }}
        @endif

        @if ($paginator->hasPages())
            <div class="snp-surat-pagination flex flex-wrap items-center justify-between gap-3 px-1 py-2">
                <p class="text-sm text-slate-600">{{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }} surat</p>
                @include('layouts.partials.compact-pagination', ['paginator' => $paginator])
            </div>
        @endif
    </div>
@else
    {{ $slot }}
@endif
