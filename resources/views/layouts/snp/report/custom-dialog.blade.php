@use('App\Services\SnpReportColumns')

<dialog id="customReportModal" class="snp-report-dialog" aria-labelledby="snp-custom-report-title">
    <form method="POST" id="customReportForm" target="_self">
        @csrf

        @foreach ($filters ?? [] as $filter => $value)
            @if (filled($value))
                <input type="hidden" name="filters[{{ $filter }}]" value="{{ $value }}">
            @endif
        @endforeach

        <header class="snp-report-dialog__header">
            <h2 id="snp-custom-report-title">Laporan Kustom</h2>
            <button type="button" id="closeCustomReportModalBtn" class="snp-workflow-button"
                aria-label="Tutup pengaturan laporan" autofocus>
                @include('layouts.sidebar-icon', ['icon' => 'close'])
            </button>
        </header>

        <div class="snp-report-dialog__body">
            <label class="snp-report-all-matching">
                <input type="checkbox" name="all_records" value="1" class="snp-report-check" @disabled($records->total() === 0)>
                <span>
                    <strong>Gunakan semua {{ number_format($records->total(), 0, ',', '.') }} surat hasil filter</strong>
                    <small>Mencakup semua halaman dan semua butir.</small>
                </span>
            </label>

            <fieldset id="snpCustomManualSelection" class="snp-report-dialog__section">
                <div id="customReportRecordIds"></div>
                <div class="snp-report-dialog__section-heading">
                    <h3>Butir SNP</h3>
                    <button type="button" id="selectAllCustomButirBtn" class="snp-workflow-button">Pilih Semua Butir</button>
                </div>
                <div id="customReportButirList" class="snp-report-choice-list" aria-label="Pilih butir SNP">
                    <p>Centang surat pada daftar untuk memilih butir.</p>
                </div>

                <details class="snp-report-unit-options">
                    <summary>Filter unit kerja <span class="snp-report-optional">Opsional</span></summary>
                    <div class="snp-report-choice-grid">
                        <section aria-labelledby="snp-report-unit-tanggapan">
                            <div class="snp-report-dialog__section-heading">
                                <h4 id="snp-report-unit-tanggapan">Tanggapan</h4>
                                <button type="button" id="selectAllTanggapanUnitBtn" class="snp-workflow-link">Pilih Semua</button>
                            </div>
                            <div id="customReportTanggapanUnitList" class="snp-report-choice-list snp-report-choice-list--units">
                                <p>Pilih butir SNP terlebih dahulu.</p>
                            </div>
                        </section>
                        <section aria-labelledby="snp-report-unit-tindak-lanjut">
                            <div class="snp-report-dialog__section-heading">
                                <h4 id="snp-report-unit-tindak-lanjut">Tindak Lanjut</h4>
                                <button type="button" id="selectAllTindakLanjutUnitBtn" class="snp-workflow-link">Pilih Semua</button>
                            </div>
                            <div id="customReportTindakLanjutUnitList" class="snp-report-choice-list snp-report-choice-list--units">
                                <p>Pilih butir SNP terlebih dahulu.</p>
                            </div>
                        </section>
                    </div>
                </details>
            </fieldset>

            <section class="snp-report-dialog__section" aria-labelledby="snp-report-columns-title">
                <div class="snp-report-dialog__section-heading">
                    <div>
                        <h3 id="snp-report-columns-title">Kolom laporan</h3>
                        <p>Pilih minimal satu kolom.</p>
                    </div>
                    <button type="button" id="selectAllCustomFieldsBtn" class="snp-workflow-button">Pilih Semua Kolom</button>
                </div>
                <div class="snp-report-choice-grid snp-report-column-options">
                    @foreach (SnpReportColumns::CUSTOM_FIELDS as $fieldKey => $fieldLabel)
                        <label>
                            <input type="checkbox" name="fields[]" value="{{ $fieldKey }}" checked
                                class="custom-field-checkbox snp-report-check">
                            <span>{{ $fieldLabel }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="snp-report-choice-grid snp-report-letter-options">
                    <label id="snpReportDateOptions" class="snp-report-field">
                        <span>Format tanggal surat</span>
                        <select name="letter_date_format">
                            @foreach (SnpReportColumns::DATE_FORMATS as $format => $label)
                                <option value="{{ $format }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label id="snpReportGroupOptions" class="snp-report-page-selection">
                        <input type="checkbox" name="group_letter_fields" value="1" class="snp-report-check">
                        <span>Gabungkan kolom surat yang dipilih</span>
                    </label>
                </div>
            </section>
        </div>

        <footer class="snp-report-dialog__footer" data-snp-report-file-area>
            <p role="status" class="snp-report-feedback" id="snpCustomReportValidation" hidden></p>
            <p role="status" class="snp-report-feedback" data-snp-report-file-status hidden></p>
            <div class="snp-report-dialog__actions">
                <button type="button" id="cancelCustomReportModalBtn" class="snp-workflow-button">Batal</button>
                <button type="submit" formaction="{{ route('snp.report.cetak-excel-custom') }}"
                    class="snp-workflow-button" data-snp-report-file data-navigation-loading="off" data-snp-custom-action>
                    @include('layouts.sidebar-icon', ['icon' => 'download'])
                    Unduh Excel
                </button>
                <button type="submit" formaction="{{ route('snp.report.cetak-custom') }}" formtarget="_self"
                    class="snp-workflow-button snp-workflow-button--primary" data-report-pdf-preview data-snp-custom-action>
                    @include('layouts.sidebar-icon', ['icon' => 'eye'])
                    Pratinjau PDF
                </button>
            </div>
        </footer>
    </form>
</dialog>
