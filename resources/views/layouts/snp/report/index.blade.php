@use('App\Models\SnpArsip')
@use('App\Services\SnpArchiveReport')
@use('App\Services\SnpButirWorkflow')
@use('App\Services\WorkflowReportHistory')

<x-app-layout>
    @php
        $activeFilters = collect($filters ?? [])->filter(fn ($value) => filled($value));
        $advancedCount = $activeFilters->except(['keyword'])->count();
        $unitOptions = $unitKerjas->mapWithKeys(fn ($unit) => [$unit->id => $unit->kode_unit.' - '.$unit->nama_unit]);
        $selectFilters = [
            'status' => ['Status surat', 'Semua status', $statusSuratOptions ?? \App\Enums\SuratStatus::options()],
            'komite_id' => ['Komite', 'Semua komite', $komites->mapWithKeys(fn ($komite) => [$komite->id => $komite->kode_komite.' - '.$komite->nama_komite])],
            'direktorat_id' => ['Direktorat Penanggung Jawab', 'Semua direktorat', $direktorats->pluck('nama_direktorat', 'id')],
            'unit_kerja_utama_id' => ['Unit Kerja Utama', 'Semua unit kerja utama', $unitOptions],
            'unit_kerja_pendukung_id' => ['PIC Pendukung', 'Semua PIC pendukung', $unitOptions],
        ];
    @endphp
    <div class="snp-workflow snp-report" lang="id" data-report-index data-report-module="snp">
        <header class="snp-workflow-heading snp-report-heading">
            <div>
                <h1>Cetak Laporan SNP</h1>
                <p>Pilih jenis laporan dan parameter pencetakan.</p>
            </div>

            <form method="GET" action="{{ route('snp.report.monitoring') }}" class="snp-report-monitoring"
                aria-label="Unduh Monitoring" data-snp-report-file-area data-navigation-loading="off">
                <div class="snp-report-monitoring__controls">
                    <label for="snp-monitoring-year" class="snp-report-field">
                        <span>Tahun surat</span>
                        <select id="snp-monitoring-year" name="tahun">
                            <option value="">Semua tahun</option>
                            @foreach ($monitoringYears ?? [] as $year)
                                <option value="{{ $year }}">{{ $year }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="snp-workflow-button" data-snp-report-file>
                        @include('layouts.sidebar-icon', ['icon' => 'download'])
                        Unduh Monitoring
                    </button>
                </div>
                <p role="status" class="snp-report-feedback" data-snp-report-file-status hidden></p>
            </form>
        </header>

        @if ($errors->any())
            <div role="alert" class="snp-workflow-notice snp-workflow-notice--error">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="GET" action="{{ route('snp.report.index') }}" class="snp-workflow-toolbar snp-report-filter"
            aria-label="Cari dan filter surat" x-data="{ advancedOpen: false }">
            <div class="snp-workflow-toolbar__controls snp-report-filter__controls">
                <div class="snp-workflow-toolbar__search">
                    <label for="snp-report-keyword" class="sr-only">Cari ID, nomor, atau perihal surat</label>
                    <div>
                        @include('layouts.sidebar-icon', ['icon' => 'search'])
                        <input type="search" id="snp-report-keyword" name="keyword" value="{{ request('keyword') }}"
                            placeholder="Cari ID, nomor, atau perihal surat">
                    </div>
                </div>
                <div class="snp-report-filter__actions">
                    <button type="submit" class="snp-workflow-button snp-workflow-button--primary">Cari</button>
                    <button type="button" class="snp-workflow-button" @click="advancedOpen = !advancedOpen"
                        :aria-expanded="advancedOpen.toString()" aria-controls="snp-report-advanced-filters">
                        @include('layouts.sidebar-icon', ['icon' => 'filter'])
                        Filter Lanjutan{{ $advancedCount ? ' ('.$advancedCount.')' : '' }}
                    </button>
                    @if ($activeFilters->isNotEmpty())
                        <a href="{{ route('snp.report.index') }}" class="snp-workflow-link">Reset</a>
                    @endif
                </div>
            </div>

            <div id="snp-report-advanced-filters" class="snp-workflow-toolbar__panel"
                x-show="advancedOpen" x-cloak x-transition.opacity.duration.200ms>
                <div class="snp-report-fields">
                    @foreach ($selectFilters as $name => [$label, $placeholder, $options])
                        <label class="snp-report-field">
                            <span>{{ $label }}</span>
                            <select name="{{ $name }}">
                                <option value="">{{ $placeholder }}</option>
                                @foreach ($options as $value => $label)
                                    <option value="{{ $value }}"
                                        @selected(request($name) == $value || ($name === 'status' && $value === 'proses' && request('status') === 'dalam_proses'))>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <label class="snp-report-field">
                        <span>Tanggal surat mulai</span>
                        <input type="date" name="tanggal_mulai" value="{{ request('tanggal_mulai') }}">
                    </label>
                    <label class="snp-report-field">
                        <span>Tanggal surat selesai</span>
                        <input type="date" name="tanggal_selesai" value="{{ request('tanggal_selesai') }}">
                    </label>
                </div>

                <button type="submit" class="snp-workflow-button snp-workflow-button--primary mt-4">Terapkan Filter</button>
            </div>
        </form>

        <div class="snp-report-workspace">
            <form method="POST" action="{{ route('snp.report.cetak') }}" id="reportForm"
                class="snp-report-panel" aria-labelledby="snp-report-list-title">
                @csrf
                <div class="snp-report-panel__header">
                    <div>
                        <h2 id="snp-report-list-title">Daftar Surat SNP</h2>
                        <p>{{ number_format($records->total(), 0, ',', '.') }} surat</p>
                    </div>
                    @if ($records->isNotEmpty())
                        <label class="snp-report-page-selection">
                            <input type="checkbox" id="selectAllReportRecords" class="snp-report-check">
                            <span>Pilih semua di halaman ini</span>
                        </label>
                    @endif
                </div>

                @if ($records->isNotEmpty())
                    <ul class="snp-report-letters" aria-label="Surat SNP">
                        @foreach ($records as $record)
                            @php
                                $isArchive = $record instanceof SnpArsip;
                                $reportId = $isArchive ? SnpArchiveReport::recordId($record) : $record->id;
                                $displayId = $isArchive ? SnpArchiveReport::displayId($record) : $record->id_snp;
                                $status = $isArchive ? $record->statusSuratArsip() : $record->status;
                                $butirCount = $isArchive ? count($record->butir ?? []) : $record->butir_snp_count;
                                $butirsForReport = $isArchive ? ($archiveChoices[$record->id] ?? []) : $record->butirSnp
                                    ->map(function ($butir) use ($record) {
                                        $butir->setRelation('record', $record);
                                        $unitOptions = app(WorkflowReportHistory::class)->unitOptions($butir);

                                        return [
                                            'id' => $butir->id,
                                            'id_butir_snp' => $butir->id_butir_snp,
                                            'butir_snp' => $butir->butir_snp,
                                            'tanggapan_units' => $unitOptions,
                                            'tindak_lanjut_units' => $unitOptions,
                                        ];
                                    })
                                    ->values();
                            @endphp
                            <li>
                                <label class="snp-report-letter">
                                    <input type="checkbox" name="record_ids[]" value="{{ $reportId }}"
                                        data-record-label="{{ $record->nomor_surat ?? $displayId }}" data-butirs='@json($butirsForReport)'
                                        aria-label="Pilih surat {{ $displayId }}" class="record-report-checkbox snp-report-check">
                                    <span class="snp-surat-card__icon snp-report-letter__icon" aria-hidden="true">
                                        @include('layouts.sidebar-icon', ['icon' => 'document'])
                                    </span>
                                    <span class="snp-report-letter__main">
                                        <strong class="snp-surat-card__number">{{ $displayId }}</strong>
                                        <span class="snp-report-letter__subject">{{ $record->perihal_surat }}</span>
                                        <span class="snp-report-letter__meta">
                                            @if ($record->nomor_surat && $record->nomor_surat !== $displayId)
                                                <span>{{ $record->nomor_surat }}</span>
                                            @endif
                                            @if ($record->tanggal_surat)
                                                <time datetime="{{ $record->tanggal_surat->format('Y-m-d') }}">{{ $record->tanggal_surat->format('d/m/Y') }}</time>
                                            @endif
                                            @if ($isArchive)
                                                <span class="snp-workflow-badge snp-report-letter__archive">{{ SnpArsip::TAG }}</span>
                                            @endif
                                        </span>
                                    </span>
                                    <span class="snp-report-letter__status">
                                        <span class="snp-surat-card__count">{{ $butirCount }} butir</span>
                                        <span class="snp-workflow-badge" data-status="{{ $status }}">
                                            {{ $isArchive ? SnpButirWorkflow::statusLabel($status) : $record->statusLabel() }}
                                        </span>
                                    </span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="snp-report-empty">
                        @include('layouts.sidebar-icon', ['icon' => 'document'])
                        <h3>{{ $activeFilters->isNotEmpty() ? 'Tidak ada surat yang cocok dengan filter.' : 'Tidak ada surat SNP di halaman ini.' }}</h3>
                        @if ($activeFilters->isNotEmpty())
                            <a class="snp-workflow-link" href="{{ route('snp.report.index') }}">Reset Filter</a>
                        @endif
                    </div>
                @endif

                @if ($records->hasPages())
                    <div class="snp-report-panel__footer snp-workflow-pagination">
                        @if ($records->isNotEmpty())
                            <span>{{ $records->firstItem() }}–{{ $records->lastItem() }} dari {{ number_format($records->total(), 0, ',', '.') }} surat</span>
                        @endif
                        @include('layouts.partials.compact-pagination', ['paginator' => $records, 'workflowNavigation' => true])
                    </div>
                @endif
            </form>

            <aside class="snp-report-panel snp-report-options" aria-labelledby="snp-report-type-title">
                <fieldset>
                    <legend id="snp-report-type-title">Jenis laporan</legend>
                    <div class="snp-report-types">
                        <label>
                            <input type="radio" class="sr-only" name="report_type" value="standard" data-snp-report-type checked>
                            @include('layouts.sidebar-icon', ['icon' => 'document'])
                            <span><strong>Standar</strong><small>Format laporan lengkap</small></span>
                        </label>
                        <label>
                            <input type="radio" class="sr-only" name="report_type" value="custom" data-snp-report-type>
                            @include('layouts.sidebar-icon', ['icon' => 'filter'])
                            <span><strong>Kustom</strong><small>Pilih butir dan kolom laporan</small></span>
                        </label>
                    </div>
                </fieldset>
                <div class="snp-report-options__summary">
                    <strong role="status" aria-live="polite" data-snp-report-selection-count>0 surat dipilih</strong>
                    <p data-snp-report-selection-hint>Centang surat untuk menyiapkan laporan.</p>
                </div>

                <div class="snp-report-options__actions" data-snp-report-actions="standard" data-snp-report-file-area>
                    <button type="submit" class="snp-workflow-button snp-workflow-button--primary"
                        form="reportForm" formaction="{{ route('snp.report.cetak') }}" formtarget="_self"
                        data-report-pdf-preview data-snp-report-selected-action disabled>
                        @include('layouts.sidebar-icon', ['icon' => 'eye'])
                        Pratinjau PDF
                    </button>
                    <button type="submit" class="snp-workflow-button" form="reportForm"
                        formaction="{{ route('snp.report.cetak-excel') }}" data-snp-report-file
                        data-navigation-loading="off" data-snp-report-selected-action disabled>
                        @include('layouts.sidebar-icon', ['icon' => 'download'])
                        Unduh Excel
                    </button>
                    <p class="snp-report-feedback" role="status" data-snp-report-file-status hidden></p>
                </div>
                <div class="snp-report-options__actions" data-snp-report-actions="custom" hidden>
                    <button type="button" id="openCustomReportModalBtn" aria-haspopup="dialog"
                        class="snp-workflow-button snp-workflow-button--primary" @disabled($records->total() === 0)>
                        @include('layouts.sidebar-icon', ['icon' => 'filter'])
                        Atur Laporan Kustom
                    </button>
                </div>
            </aside>
        </div>

        @include('layouts.snp.report.custom-dialog')
    </div>
</x-app-layout>
