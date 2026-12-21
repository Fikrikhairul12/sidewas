@use('App\Models\SnpArsip')
@use('App\Services\SnpArchiveReport')
@use('App\Services\SnpButirWorkflow')
@use('App\Services\SnpReportColumns')

<x-app-layout>
    <div class="space-y-6" data-report-index data-report-module="snp">
        <div class="flex flex-col gap-4 rounded-2xl border border-blue-100 bg-white p-6 shadow-sm lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                    SNP Dewas
                </p>

                <h1 class="mt-2 text-3xl font-bold text-slate-800">
                    Cetak Report SNP
                </h1>

                <p class="mt-2 text-sm text-slate-500">
                    Pilih satu atau lebih surat SNP, tinjau isi report, lalu download PDF.
                </p>
            </div>
            <form method="GET" action="{{ route('snp.report.monitoring') }}" class="flex shrink-0 flex-wrap items-end gap-2">
                <div>
                    <label for="snp-monitoring-year" class="mb-1.5 block text-sm font-medium text-slate-700">Tahun surat</label>
                    <select id="snp-monitoring-year" name="tahun"
                        class="min-h-10 rounded-xl border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">Semua tahun</option>
                        @foreach ($monitoringYears ?? [] as $year)
                            <option value="{{ $year }}">{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit"
                    class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-blue-700 px-4 text-sm font-semibold text-white transition hover:bg-blue-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700">
                    @include('layouts.sidebar-icon', ['icon' => 'download', 'iconClass' => 'h-4 w-4 shrink-0'])
                    Unduh Monitoring
                </button>
            </form>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="rounded-2xl border border-blue-100 bg-white shadow-sm">
            <div class="border-b border-blue-50 px-6 py-5">
                <form method="GET" action="{{ route('snp.report.index') }}">
                    <div class="grid gap-4 md:grid-cols-4">
                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Direktorat Penanggung Jawab
                            </label>
                            <select name="direktorat_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Direktorat</option>
                                @foreach ($direktorats as $direktorat)
                                    <option value="{{ $direktorat->id }}" @selected(request('direktorat_id') == $direktorat->id)>
                                        {{ $direktorat->nama_direktorat }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Unit Kerja Utama
                            </label>
                            <select name="unit_kerja_utama_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Unit Kerja Utama</option>
                                @foreach ($unitKerjas as $unit)
                                    <option value="{{ $unit->id }}" @selected(request('unit_kerja_utama_id') == $unit->id)>
                                        {{ $unit->kode_unit }} - {{ $unit->nama_unit }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                PIC Pendukung
                            </label>
                            <select name="unit_kerja_pendukung_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua PIC Pendukung</option>
                                @foreach ($unitKerjas as $unit)
                                    <option value="{{ $unit->id }}" @selected(request('unit_kerja_pendukung_id') == $unit->id)>
                                        {{ $unit->kode_unit }} - {{ $unit->nama_unit }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">Komite</label>
                            <select name="komite_id"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Komite</option>
                                @foreach ($komites as $komite)
                                    <option value="{{ $komite->id }}" @selected(request('komite_id') == $komite->id)>
                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Status
                            </label>
                            <select name="status"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Semua Status</option>
                                @foreach (($statusSuratOptions ?? \App\Enums\SuratStatus::options()) as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value || ($value === 'proses' && request('status') === 'dalam_proses'))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Tanggal Mulai
                            </label>
                            <input type="date" name="tanggal_mulai" value="{{ request('tanggal_mulai') }}"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Tanggal Selesai
                            </label>
                            <input type="date" name="tanggal_selesai" value="{{ request('tanggal_selesai') }}"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Kata Kunci
                            </label>
                            <input type="text" name="keyword" value="{{ request('keyword') }}"
                                placeholder="Cari ID SNP, nomor surat, perihal..."
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        </div>
                    </div>

                    <div class="mt-4 flex justify-end gap-3">
                        <a href="{{ route('snp.report.index') }}"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Reset
                        </a>

                        <button type="submit"
                            class="rounded-xl px-4 py-2 text-sm font-semibold text-white hover:opacity-90"
                            style="background-color: #2377b9;">
                            Terapkan Filter
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <form method="POST" id="reportForm">
            @csrf

            <div class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-blue-50 px-6 py-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-800">
                            Daftar Surat SNP
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Centang surat yang ingin dimasukkan ke report.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="button" id="openReportFormatModalBtn"
                            class="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Cetak Report
                        </button>

                        <button type="button" id="openCustomReportModalBtn"
                            class="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-sm hover:opacity-90"
                            style="background-color: #6bb17e;">
                            Cetak Report Custom
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50">
                            <tr>
                                <th
                                    class="px-6 py-4 text-center text-xs font-bold uppercase tracking-wider text-slate-600">
                                    Pilih
                                </th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                    ID SNP
                                </th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                    Informasi Surat
                                </th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                    Jumlah Butir
                                </th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-600">
                                    Status
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse ($records as $record)
                                @php
                                    $isArchive = $record instanceof SnpArsip;
                                    $reportId = $isArchive ? SnpArchiveReport::recordId($record) : $record->id;
                                    $displayId = $isArchive ? SnpArchiveReport::displayId($record) : $record->id_snp;
                                    $status = $isArchive ? $record->statusSuratArsip() : $record->status;
                                    $butirCount = $isArchive ? count($record->butir ?? []) : $record->butir_snp_count;
                                @endphp
                                <tr class="hover:bg-blue-50/40">
                                    <td class="px-6 py-5 text-center align-top">
                                        @php
                                            $butirsForReport = $isArchive ? ($archiveChoices[$record->id] ?? []) : $record->butirSnp
                                                ->map(function ($butir) use ($record) {
                                                    $butir->setRelation('record', $record);
                                                    $unitOptions = app(\App\Services\WorkflowReportHistory::class)->unitOptions($butir);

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

                                        <input type="checkbox" name="record_ids[]" value="{{ $reportId }}"
                                            data-record-label="{{ $record->nomor_surat ?? $displayId }}"
                                            aria-label="Pilih surat {{ $displayId }}"
                                            data-butirs='@json($butirsForReport)'
                                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    </td>

                                    <td class="px-6 py-5 align-top">
                                        <p class="text-sm font-bold" style="color: #2377b9;">
                                            {{ $displayId }}
                                        </p>
                                        @if ($isArchive)
                                            <span class="mt-2 inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                                {{ SnpArsip::TAG }}
                                            </span>
                                        @endif
                                    </td>

                                    <td class="px-6 py-5 align-top">
                                        <p class="text-sm font-semibold text-slate-800">
                                            {{ $record->nomor_surat }}
                                        </p>
                                        <p class="mt-1 text-sm text-slate-500">
                                            {{ $record->tanggal_surat ? \Carbon\Carbon::parse($record->tanggal_surat)->format('d/m/Y') : '-' }}
                                        </p>
                                        <p class="mt-2 text-sm font-medium uppercase text-slate-700">
                                            {{ $record->perihal_surat }}
                                        </p>
                                    </td>

                                    <td class="px-6 py-5 align-top text-sm text-slate-700">
                                        {{ $butirCount }} butir
                                    </td>

                                    <td class="px-6 py-5 align-top">
                                        <span
                                            class="inline-flex text-center rounded-full px-3 py-1 text-xs font-bold"
                                            style="background-color: {{ \App\Enums\SuratStatus::colorFor($status) }}; color: {{ \App\Enums\SuratStatus::textColorFor($status) }};">
                                            {{ $isArchive ? SnpButirWorkflow::statusLabel($status) : $record->statusLabel() }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-sm text-slate-500">
                                        Belum ada data SNP.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-slate-100 px-6 py-4">
                    @include('layouts.partials.compact-pagination', ['paginator' => $records])
                </div>
            </div>
        </form>

        <div id="customReportModal"
            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 px-4">

            <div class="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-2xl bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <h2 class="text-xl font-bold text-slate-800">
                            Cetak Report Custom
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Pilih butir SNP dan kolom yang ingin ditampilkan di report.
                        </p>
                    </div>

                    <button type="button" id="closeCustomReportModalBtn"
                        class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ✕
                    </button>
                </div>

                <form method="POST" id="customReportForm" target="_self">
                    @csrf

                    @foreach ($filters ?? [] as $filter => $value)
                        @if (filled($value))
                            <input type="hidden" name="filters[{{ $filter }}]" value="{{ $value }}">
                        @endif
                    @endforeach

                    <div class="space-y-6 px-6 py-5">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-blue-100 bg-blue-50/50 p-4">
                            <input type="checkbox" name="all_records" value="1" @disabled($records->total() === 0)
                                class="mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-sm font-semibold text-slate-800">Pilih semua surat SNP ({{ $records->total() }})</span>
                                <span class="mt-1 block text-xs text-slate-600">Mencakup semua halaman sesuai filter, termasuk semua butir dari surat tersebut.</span>
                            </span>
                        </label>

                        <fieldset id="snpCustomManualSelection" class="min-w-0 space-y-6">
                        <div id="customReportRecordIds"></div>
                        <div>
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h3 class="text-sm font-bold uppercase tracking-wide text-slate-600">
                                        Pilih Butir SNP
                                    </h3>
                                    <p class="mt-1 text-sm text-slate-500">
                                        Pilih butir dari surat SNP yang sudah dicentang.
                                    </p>
                                </div>

                                <button type="button" id="selectAllCustomButirBtn"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">
                                    Pilih Semua Butir
                                </button>
                            </div>

                            <div id="customReportButirList"
                                class="mt-4 grid max-h-72 gap-3 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <p class="text-sm text-slate-400">
                                    Pilih surat SNP terlebih dahulu.
                                </p>
                            </div>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <div class="mb-2 flex items-center justify-between gap-3">
                                    <label class="block text-sm font-semibold text-slate-700">
                                        Filter Tanggapan dari Unit Kerja
                                    </label>

                                    <button type="button" id="selectAllTanggapanUnitBtn"
                                        class="text-xs font-bold text-blue-600 hover:text-blue-700">
                                        Pilih Semua
                                    </button>
                                </div>

                                <div id="customReportTanggapanUnitList"
                                    class="grid max-h-48 gap-2 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-sm text-slate-400">
                                        Pilih butir SNP terlebih dahulu.
                                    </p>
                                </div>

                                <p class="mt-1 text-xs text-slate-500">
                                    Dipakai kalau memilih kolom Tanggapan Unit Kerja.
                                    Mencakup unit dari seluruh putaran, termasuk data lama tanpa identitas unit.
                                </p>
                            </div>

                            <div>
                                <div class="mb-2 flex items-center justify-between gap-3">
                                    <label class="block text-sm font-semibold text-slate-700">
                                        Filter Tindak Lanjut dari Unit Kerja
                                    </label>

                                    <button type="button" id="selectAllTindakLanjutUnitBtn"
                                        class="text-xs font-bold text-blue-600 hover:text-blue-700">
                                        Pilih Semua
                                    </button>
                                </div>

                                <div id="customReportTindakLanjutUnitList"
                                    class="grid max-h-48 gap-2 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-sm text-slate-400">
                                        Pilih butir SNP terlebih dahulu.
                                    </p>
                                </div>

                                <p class="mt-1 text-xs text-slate-500">
                                    Dipakai kalau memilih kolom Tindak Lanjut Unit Kerja.
                                </p>
                            </div>
                        </div>
                        </fieldset>

                        <div>
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h3 class="text-sm font-bold uppercase tracking-wide text-slate-600">
                                        Pilih Kolom Report
                                    </h3>
                                    <p class="mt-1 text-sm text-slate-500">
                                        Kolom yang dicentang akan muncul di PDF/Excel.
                                    </p>
                                </div>

                                <button type="button" id="selectAllCustomFieldsBtn"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">
                                    Pilih Semua Kolom
                                </button>
                            </div>

                            <div class="mt-4 grid gap-3 md:grid-cols-2">
                                @foreach (SnpReportColumns::CUSTOM_FIELDS as $fieldKey => $fieldLabel)
                                    <label
                                        class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 hover:bg-blue-50">
                                        <input type="checkbox" name="fields[]" value="{{ $fieldKey }}" checked
                                            class="custom-field-checkbox rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                        <span>{{ $fieldLabel }}</span>
                                    </label>
                                @endforeach
                            </div>

                            <div class="mt-4 flex flex-wrap items-end gap-x-6 gap-y-3">
                                <label id="snpReportDateOptions" class="text-sm font-medium text-slate-700">
                                    <span class="mb-1 block">Format tanggal surat</span>
                                    <select name="letter_date_format" class="rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                                        @foreach (SnpReportColumns::DATE_FORMATS as $format => $label)
                                            <option value="{{ $format }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label id="snpReportGroupOptions" class="cursor-pointer pb-2 text-sm text-slate-700">
                                    <input type="checkbox" name="group_letter_fields" value="1"
                                        class="mr-2 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    Gabungkan kolom surat yang dipilih
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap justify-end gap-3 border-t border-slate-100 px-6 py-4">
                        <button type="button" id="cancelCustomReportModalBtn"
                            class="rounded-xl border border-slate-200 px-5 py-3 text-sm font-bold text-slate-600 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit" formaction="{{ route('snp.report.cetak-custom') }}" formmethod="POST"
                            formtarget="_self" data-report-pdf-preview
                            class="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Pratinjau PDF Custom
                        </button>

                        <button type="submit" formaction="{{ route('snp.report.cetak-excel-custom') }}"
                            formmethod="POST"
                            class="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-sm hover:opacity-90"
                            style="background-color: #6bb17e;">
                            Cetak Excel Custom
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div id="reportFormatModal"
            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 px-4">

            <div class="w-full max-w-md rounded-2xl bg-white shadow-2xl">
                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <h2 class="text-xl font-bold text-slate-800">
                            Pilih Format Report
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Pilih format file yang ingin dicetak.
                        </p>
                    </div>

                    <button type="button" id="closeReportFormatModalBtn"
                        class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ✕
                    </button>
                </div>

                <div class="grid gap-3 px-6 py-5">
                    <button type="submit" form="reportForm" formaction="{{ route('snp.report.cetak') }}"
                        formmethod="POST" formtarget="_self" data-report-pdf-preview
                        class="rounded-xl px-5 py-4 text-sm font-bold text-white shadow-sm hover:opacity-90"
                        style="background-color: #2377b9;">
                        Pratinjau PDF
                    </button>

                    <button type="submit" form="reportForm" formaction="{{ route('snp.report.cetak-excel') }}"
                        formmethod="POST"
                        class="rounded-xl px-5 py-4 text-sm font-bold text-white shadow-sm hover:opacity-90"
                        style="background-color: #6bb17e;">
                        Cetak Excel
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
