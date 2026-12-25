<x-app-layout>
    @php($isSnpReport = ($reportModule ?? null) === 'snp')

    <div @class(['snp-workflow snp-report-preview' => $isSnpReport, 'space-y-4' => ! $isSnpReport])
        data-compact-preview="{{ $isSnpReport ? 'true' : 'false' }}"
        x-data="{
            zoom: 125,
            loading: true,
            init() {
                if (this.$el.dataset.compactPreview === 'true' && matchMedia('(max-width: 639px)').matches) {
                    this.zoom = 100;
                }
                this.$nextTick(() => {
                    const document = this.$refs.reportPreview?.contentDocument;
                    if (document?.URL === 'about:srcdoc' && document.readyState === 'complete') this.previewReady();
                });
            },
            applyZoom() {
                const previewDocument = this.$refs.reportPreview?.contentDocument;
                if (previewDocument) previewDocument.documentElement.style.zoom = this.zoom + '%';
            },
            previewReady() {
                this.applyZoom();
                this.loading = false;
            },
        }">
        <header @class([
            'snp-workflow-heading snp-report-heading' => $isSnpReport,
            'flex flex-col gap-4 rounded-2xl border border-blue-100 bg-white p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between' => ! $isSnpReport,
        ])>
            <div>
                @if (! $isSnpReport)
                    <p class="text-sm font-semibold uppercase tracking-wide text-sidewas-blue">Review sebelum download</p>
                @endif
                <h1 @class(['mt-1 text-2xl font-bold text-slate-800' => ! $isSnpReport])>{{ $title }}</h1>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $backRoute ?? route('snp.report.index') }}"
                    @isset($reportModule) data-report-return="{{ $backRoute ?? route('snp.report.index') }}" data-report-module="{{ $reportModule }}" @endisset
                    @class(['snp-workflow-button' => $isSnpReport, 'rounded-xl border border-slate-200 px-5 py-3 text-sm font-bold text-slate-600 hover:bg-slate-50' => ! $isSnpReport])>
                    @if ($isSnpReport) @include('layouts.sidebar-icon', ['icon' => 'arrow-left']) @endif
                    Kembali
                </a>

                <form method="POST" action="{{ $downloadRoute }}" data-navigation-loading="off" @if ($isSnpReport) data-snp-report-file-area @endif>
                    @csrf
                    <input type="hidden" name="_download" value="1">

                    @foreach ($downloadParameters as $parameterName => $parameterValues)
                        @if (!is_array($parameterValues))
                            <input type="hidden" name="{{ $parameterName }}" value="{{ is_bool($parameterValues) ? (int) $parameterValues : $parameterValues }}">
                        @elseif (array_is_list($parameterValues))
                            @foreach ($parameterValues as $parameterValue)
                                <input type="hidden" name="{{ $parameterName }}[]" value="{{ $parameterValue }}">
                            @endforeach
                        @else
                            @foreach ($parameterValues as $key => $parameterValue)
                                <input type="hidden" name="{{ $parameterName }}[{{ $key }}]" value="{{ $parameterValue }}">
                            @endforeach
                        @endif
                    @endforeach

                    <button type="submit" @if ($isSnpReport) data-snp-report-file @endif
                        @class([
                            'snp-workflow-button snp-workflow-button--primary' => $isSnpReport,
                            'rounded-xl bg-sidewas-blue px-5 py-3 text-sm font-bold text-white hover:opacity-90' => ! $isSnpReport,
                        ])>
                        @if ($isSnpReport)
                            @include('layouts.sidebar-icon', ['icon' => 'download'])
                            Unduh PDF
                        @else
                            Download {{ $filename }}
                        @endif
                    </button>
                    @if ($isSnpReport)
                        <p role="status" class="snp-report-feedback" data-snp-report-file-status hidden></p>
                    @endif
                </form>
            </div>
        </header>

        <section @class([
            'snp-report-panel snp-report-preview__viewer' => $isSnpReport,
            'rounded-2xl border border-slate-200 bg-slate-200 p-3 shadow-sm' => ! $isSnpReport,
        ]) aria-label="Pratinjau dokumen">
            <div @class([
                'snp-report-preview__toolbar' => $isSnpReport,
                'mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white px-4 py-3' => ! $isSnpReport,
            ])>
                @if ($isSnpReport)
                    <span class="text-sm text-slate-600" role="status" x-text="loading ? 'Memuat pratinjau…' : 'Pratinjau dokumen'">Memuat pratinjau…</span>
                @else
                    <p class="text-sm text-slate-500">Perbesar tampilan untuk membaca isi. Zoom tidak mengubah hasil PDF.</p>
                @endif

                <div class="flex flex-wrap items-center gap-2" aria-label="Ukuran pratinjau">
                    <button type="button" @click="zoom = Math.max(75, zoom - 25); applyZoom()"
                        :disabled="zoom <= 75" aria-label="Perkecil pratinjau"
                        @class(['snp-workflow-button' => $isSnpReport, 'rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold text-slate-600' => ! $isSnpReport])>
                        −
                    </button>

                    <span class="min-w-12 text-center text-sm font-bold text-slate-700" x-text="zoom + '%'">125%</span>

                    <button type="button" @click="zoom = Math.min(200, zoom + 25); applyZoom()"
                        :disabled="zoom >= 200" aria-label="Perbesar pratinjau"
                        @class(['snp-workflow-button' => $isSnpReport, 'rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold text-slate-600' => ! $isSnpReport])>
                        +
                    </button>

                    <button type="button" x-show="$refs.reportPreview.requestFullscreen && document.fullscreenEnabled"
                        @click="$refs.reportPreview.requestFullscreen()"
                        @class(['snp-workflow-button' => $isSnpReport, 'rounded-lg bg-sidewas-blue px-4 py-2 text-sm font-bold text-white' => ! $isSnpReport])>
                        Layar Penuh
                    </button>
                </div>
            </div>

            <iframe x-ref="reportPreview" srcdoc="{{ $reportHtml }}" title="{{ $title }}" @load="previewReady()"
                @class(['w-full rounded-xl border-0 bg-white shadow-inner' => ! $isSnpReport])
                @if (! $isSnpReport) style="height: 75vh; min-height: 680px;" @endif></iframe>
        </section>
    </div>
</x-app-layout>
