<?php

namespace App\Http\Controllers\Snp;

use App\Exports\SnpMonitoringExport;
use App\Exports\SnpReportExport;
use App\Http\Controllers\Controller;
use App\Models\Direktorat;
use App\Models\Komite;
use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\ButirReportPdfAlignment;
use App\Services\SnpArchiveReport;
use App\Services\SnpMonitoringData;
use App\Services\SnpPerekamanList;
use App\Services\SnpReportColumns;
use App\Services\SnpReportPdfLabels;
use App\Services\SuratAwalStatusService;
use App\Services\WorkflowReportHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportSnpController extends Controller
{
    private const FILTERS = [
        'keyword', 'status', 'tanggal_mulai', 'tanggal_selesai', 'direktorat_id',
        'unit_kerja_utama_id', 'unit_kerja_pendukung_id', 'komite_id',
    ];

    private const RECORD_ID = 'regex:/\A(?:arsip:)?[1-9][0-9]*\z/';

    public function __construct(private SnpPerekamanList $list, private SnpArchiveReport $archiveReport) {}

    public function index(Request $request, SnpMonitoringData $monitoring): View
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canAccessSnpReport()) {
            abort(403, 'Anda tidak memiliki akses ke halaman report SNP.');
        }

        $statusService = new SuratAwalStatusService;
        $statusService->synchronizeModule('snp');
        $statusSuratOptions = $statusService->options('snp');

        $recordsQuery = $this->filteredRecords($request)->with([
            'butirSnp.butirPics.unitKerja',
            'putaran',
            'butirSnp.tanggapanUnit.unitKerja',
            'butirSnp.tanggapanUnit.butirPic.unitKerja',
            'butirSnp.tindakLanjuts.butirPic.unitKerja',
        ])->withCount('butirSnp');

        $filters = Arr::only($request->query(), self::FILTERS);
        $records = $this->list->paginate($recordsQuery, new Request($filters), $this->list->arsipTersedia(), perPage: 10);
        $archiveChoices = $this->archiveReport->choices($records->getCollection()->whereInstanceOf(SnpArsip::class));
        $direktorats = Direktorat::orderBy('nama_direktorat')->get();
        $unitKerjas = UnitKerja::orderBy('nama_unit')->get();
        $komites = Komite::orderBy('nama_komite')->get();

        return view('layouts.snp.report.index', compact(
            'records', 'direktorats', 'unitKerjas', 'komites', 'statusSuratOptions', 'archiveChoices', 'filters'
        ) + ['monitoringYears' => $monitoring->years()]);
    }

    public function unduhMonitoring(Request $request, SnpMonitoringExport $export): StreamedResponse
    {
        abort_unless($request->user()?->canAccessSnpReport(), 403);
        $selection = $request->validate(['tahun' => ['nullable', 'integer', 'between:1000,9999']]);
        $year = isset($selection['tahun']) ? (int) $selection['tahun'] : null;
        $writer = $export->writer($year);
        $filename = 'monitoring-snp-'.($year ?? 'semua-tahun').'.xlsx';

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function filteredRecords(Request $request): Builder
    {
        $recordsQuery = SnpRecord::query();
        $statusService = new SuratAwalStatusService;

        if ($request->filled('keyword')) {
            $keyword = $request->keyword;

            $recordsQuery->where(function ($query) use ($keyword) {
                $query->where('id_snp', 'like', "%{$keyword}%")
                    ->orWhere('nomor_surat', 'like', "%{$keyword}%")
                    ->orWhere('perihal_surat', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $statusService->applyFilter($recordsQuery, $request->status);
        }

        if ($request->filled('tanggal_mulai')) {
            $recordsQuery->whereDate('tanggal_surat', '>=', $request->tanggal_mulai);
        }

        if ($request->filled('tanggal_selesai')) {
            $recordsQuery->whereDate('tanggal_surat', '<=', $request->tanggal_selesai);
        }

        if ($request->filled('direktorat_id')) {
            $unitKerjaIds = UnitKerja::where('direktorat_id', $request->direktorat_id)
                ->pluck('id')
                ->toArray();

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($unitKerjaIds) {
                $query->where('jenis_pic', 'utama')
                    ->whereIn('unit_kerja_id', $unitKerjaIds);
            });
        }

        if ($request->filled('unit_kerja_utama_id')) {
            $unitKerjaUtamaId = $request->unit_kerja_utama_id;

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($unitKerjaUtamaId) {
                $query->where('jenis_pic', 'utama')
                    ->where('unit_kerja_id', $unitKerjaUtamaId);
            });
        }

        if ($request->filled('unit_kerja_pendukung_id')) {
            $unitKerjaPendukungId = $request->unit_kerja_pendukung_id;

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($unitKerjaPendukungId) {
                $query->where('jenis_pic', 'pendukung')
                    ->where('unit_kerja_id', $unitKerjaPendukungId);
            });
        }

        if ($request->filled('komite_id')) {
            $komiteId = $request->komite_id;

            $recordsQuery->whereHas('butirSnp.butirPics', function ($query) use ($komiteId) {
                $query->where('jenis_pic', 'komite')
                    ->where('komite_id', $komiteId);
            });
        }

        return $recordsQuery;
    }

    public function cetak(Request $request): View
    {
        $user = $this->authorizedReportUser();
        $validated = $this->validateRegularReportRequest($request);

        return $this->previewPdf(
            'layouts.snp.report.pdf',
            $this->regularReportData($validated['record_ids'], $user),
            route('snp.report.download'),
            $validated,
            'Pratinjau Report SNP Dewas',
            'report-snp-dewas.pdf'
        );
    }

    public function download(Request $request): Response
    {
        $user = $this->authorizedReportUser();
        $validated = $this->validateRegularReportRequest($request);

        return $this->downloadPdf(
            'layouts.snp.report.pdf',
            $this->regularReportData($validated['record_ids'], $user),
            'report-snp-dewas.pdf'
        );
    }

    public function cetakCustom(Request $request): View
    {
        $user = $this->authorizedReportUser();
        $validated = $this->validateCustomReportRequest($request);

        return $this->previewPdf(
            'layouts.snp.report.pdf-custom',
            $this->customReportData($validated, $user),
            route('snp.report.download-custom'),
            $validated,
            'Pratinjau Report SNP Dewas Custom',
            'report-snp-dewas-custom.pdf'
        );
    }

    public function downloadCustom(Request $request): Response
    {
        $user = $this->authorizedReportUser();
        $validated = $this->validateCustomReportRequest($request);

        return $this->downloadPdf(
            'layouts.snp.report.pdf-custom',
            $this->customReportData($validated, $user),
            'report-snp-dewas-custom.pdf'
        );
    }

    private function authorizedReportUser(): User
    {
        $user = User::find(Auth::id());

        if (! $user || ! $user->canAccessSnpReport()) {
            abort(403, 'Anda tidak memiliki akses untuk mencetak report SNP.');
        }

        (new SuratAwalStatusService)->synchronizeModule('snp');

        return $user;
    }

    /**
     * @return array{record_ids: list<int|string>}
     */
    private function validateRegularReportRequest(Request $request): array
    {
        return $request->validate([
            'record_ids' => ['required', 'array', 'list', 'min:1'],
            'record_ids.*' => [self::RECORD_ID],
        ], [
            'record_ids.required' => 'Pilih minimal satu surat SNP untuk dicetak.',
        ]);
    }

    /** @return array<string, mixed> */
    private function validateCustomReportRequest(Request $request): array
    {
        return $request->validate([
            'all_records' => ['sometimes', 'boolean'],
            'record_ids' => [Rule::requiredIf(! $request->boolean('all_records')), 'array', 'list', 'min:1'],
            'record_ids.*' => [self::RECORD_ID],
            'butir_ids' => ['sometimes', 'array', 'list'],
            'butir_ids.*' => ['regex:/\A(?:[1-9][0-9]*|arsip:[1-9][0-9]*:[a-f0-9-]{36})\z/i'],
            'fields' => ['required', 'array', 'list', 'min:1'],
            'fields.*' => ['string'],
            'letter_date_format' => ['sometimes', Rule::in(array_keys(SnpReportColumns::DATE_FORMATS))],
            'group_letter_fields' => ['sometimes', 'boolean'],
            'filters' => ['sometimes', 'array:'.implode(',', self::FILTERS)],
            'filters.keyword' => ['nullable', 'string'],
            'filters.status' => ['nullable', 'string'],
            'filters.tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'filters.tanggal_selesai' => ['nullable', 'date_format:Y-m-d'],
            'filters.direktorat_id' => ['nullable', 'integer'],
            'filters.unit_kerja_utama_id' => ['nullable', 'integer'],
            'filters.unit_kerja_pendukung_id' => ['nullable', 'integer'],
            'filters.komite_id' => ['nullable', 'integer'],
            'tanggapan_unit_kerja_ids' => ['nullable', 'array'],
            'tanggapan_unit_kerja_ids.*' => ['integer'],
            'tindak_lanjut_unit_kerja_ids' => ['nullable', 'array'],
            'tindak_lanjut_unit_kerja_ids.*' => ['integer'],
        ], [
            'record_ids.required' => 'Pilih minimal satu surat SNP untuk dicetak.',
            'fields.required' => 'Pilih minimal satu kolom report.',
        ]);
    }

    /** @param array<string, mixed> $selection */
    private function reportRecords(array $selection, bool $custom = false, bool $letterOnly = false): array
    {
        $all = (bool) ($selection['all_records'] ?? false);
        $filters = new Request($selection['filters'] ?? []);
        $recordIds = collect($selection['record_ids'] ?? [])->map('strval');
        $activeIds = $recordIds->filter(fn (string $id): bool => ctype_digit($id))->values()->all();
        $archiveIds = $recordIds->reject(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): string => substr($id, strlen('arsip:')))->values()->all();
        $selectedButirs = $custom && ! $all && ! $letterOnly ? collect($selection['butir_ids'] ?? [])->map('strval') : null;
        $activeButirIds = $selectedButirs?->filter(fn (string $id): bool => ctype_digit($id))->values()->all();

        $query = ($all ? $this->filteredRecords($filters) : SnpRecord::query()->whereKey($activeIds))->withCount('butirSnp');
        if ($activeButirIds !== null) {
            $query->where(fn (Builder $records) => $records->doesntHave('butirSnp')
                ->orWhereHas('butirSnp', fn (Builder $butirs) => $butirs->whereKey($activeButirIds)));
        }
        if (! $letterOnly) {
            $query->with([
                'butirSnp' => fn ($butirs) => $butirs->when($activeButirIds !== null, fn ($items) => $items->whereIn('id', $activeButirIds))->orderBy('id'),
                'butirSnp.butirPics.unitKerja',
                'butirSnp.butirPics.komite',
                'butirSnp.tanggapan.creator',
                'butirSnp.tanggapan.butirPic.unitKerja',
                'butirSnp.tindakLanjuts.creator',
                'butirSnp.tindakLanjuts.butirPic.unitKerja',
                'butirSnp.kompilasis',
                'butirSnp.kompilasiTanggapan',
                'butirSnp.kompilasiTindakLanjut',
                'butirSnp.kompilasiTindakLanjuts',
                'butirSnp.reviews.komite',
            ]);
        }

        $records = $query->orderBy('id_snp')->get();
        if ($letterOnly) {
            $records->each(fn (SnpRecord $record) => $record->setRelation('butirSnp', new ModelCollection));
        }

        $archives = collect();
        if (($all || $archiveIds !== []) && $this->list->arsipTersedia()) {
            $archiveQuery = $all ? $this->list->filteredArchives($filters, true) : SnpArsip::query()->whereKey($archiveIds);
            if ($letterOnly) {
                $archiveQuery?->select('id', 'nomor_surat', 'tanggal_surat', 'perihal_surat', 'butir');
            }
            $archives = $archiveQuery?->orderBy('nomor_surat')->orderBy('id')->get() ?? collect();
        }

        return [
            'records' => $records,
            'archiveRows' => $this->archiveReport->rows($archives, $selectedButirs, $selection, $letterOnly),
        ];
    }

    /** @param array<string, mixed> $data */
    private function workflowPdfData(array $data, User $user): array
    {
        $data = app(WorkflowReportHistory::class)->data([
            ...$data,
            'printedBy' => $user->name ?? $user->email ?? 'User',
            'printedAt' => now()->format('d/m/Y H:i'),
        ], 'snp');

        $data['workflowReport']['butirs'] = [...$data['workflowReport']['butirs'], ...$data['archiveRows']];
        if (isset($data['letterOptions']['groupedFields'])) {
            $data['workflowReport']['labels']['surat'] = $data['fieldLabels']['surat'];
        }

        return $data;
    }

    /** @param list<int|string> $recordIds */
    private function regularReportData(array $recordIds, User $user): array
    {
        return $this->workflowPdfData($this->reportRecords(['record_ids' => $recordIds]), $user);
    }

    /** @param array<string, mixed> $validated */
    private function customReportData(array $validated, User $user, bool $pdf = true): array
    {
        $fieldLabels = $pdf ? $this->pdfFieldLabels() : $this->reportFieldLabels();
        $allowedFields = ['surat', ...array_keys(SnpReportColumns::CUSTOM_FIELDS)];
        if ($pdf) {
            $allowedFields[] = 'pic_unit';
        }
        $fields = array_values(array_intersect(array_unique($validated['fields']), $allowedFields));
        abort_if($fields === [], 422, 'Pilih minimal satu kolom report.');

        $letterOptions = ['dateFormat' => $validated['letter_date_format'] ?? 'lengkap'];
        $letterFields = array_values(array_intersect($fields, array_keys(SnpReportColumns::LETTER_FIELDS)));
        if (! empty($validated['group_letter_fields']) && count($letterFields) > 1) {
            $letterOptions['groupedFields'] = $letterFields;
            $firstLetter = $letterFields[0];
            $fields = array_values(array_diff($fields, array_slice($letterFields, 1)));
            $fields[array_search($firstLetter, $fields, true)] = 'surat';
            $fields = array_values(array_unique($fields));
            $fieldLabels['surat'] = implode(' / ', Arr::only($fieldLabels, $letterFields));
        }

        $letterOnly = SnpReportColumns::letterOnly($fields);
        $report = $this->reportRecords($validated, custom: true, letterOnly: $letterOnly);
        abort_if($report['records']->isEmpty() && $report['archiveRows']->isEmpty(), 422, 'Tidak ada surat atau butir SNP yang cocok dengan pilihan report.');

        $tanggapanUnitKerjaIds = $validated['tanggapan_unit_kerja_ids'] ?? [];
        $tindakLanjutUnitKerjaIds = $validated['tindak_lanjut_unit_kerja_ids'] ?? [];

        $data = [
            ...$report,
            'selectedFields' => $pdf ? $this->mapFieldsForPdf($fields) : $fields,
            'fieldLabels' => $fieldLabels,
            'letterOptions' => $letterOptions,
            'letterOnly' => $letterOnly,
            'tanggapanUnitKerjaIds' => $tanggapanUnitKerjaIds,
            'tindakLanjutUnitKerjaIds' => $tindakLanjutUnitKerjaIds,
        ];

        return $pdf ? $this->workflowPdfData($data, $user) : $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $downloadParameters
     */
    private function previewPdf(
        string $reportView,
        array $data,
        string $downloadRoute,
        array $downloadParameters,
        string $title,
        string $filename
    ): View {
        return view('layouts.snp.report.preview', [
            'title' => $title,
            'filename' => $filename,
            'reportHtml' => view($reportView, $data)->render(),
            'downloadRoute' => $downloadRoute,
            'downloadParameters' => $downloadParameters,
            'reportModule' => 'snp',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function downloadPdf(string $view, array $data, string $filename): Response
    {
        return Pdf::loadView($view, $data)
            ->setPaper('legal', 'landscape')
            ->setOption('isJavascriptEnabled', false)
            ->setCallbacks([...app(ButirReportPdfAlignment::class)->callbacks(), ...app(SnpReportPdfLabels::class)->callbacks()])
            ->download($filename);
    }

    private function reportFieldLabels(): array
    {
        return [
            'surat' => 'NOMOR, TANGGAL & PERIHAL SURAT',
            ...array_map('mb_strtoupper', SnpReportColumns::LETTER_FIELDS),
            'jumlah_butir' => 'JUMLAH BUTIR',
            'id_butir' => 'ID BUTIR SNP',
            'isi_butir' => 'ISI BUTIR SNP',
            'pic_unit' => 'PIC UNIT KERJA',
            'pic_utama' => 'PIC UNIT KERJA UTAMA',
            'pic_pendukung' => 'PIC UNIT KERJA PENDUKUNG',

            'tanggapan_unit' => 'TANGGAPAN UNIT KERJA',
            'tindak_lanjut_unit' => 'TINDAK LANJUT UNIT KERJA',
            'kompilasi_tanggapan' => 'KOMPILASI TANGGAPAN',
            'kompilasi_tindak_lanjut' => 'KOMPILASI TINDAK LANJUT',

            'deliverable' => 'DELIVERABLE',
            'dokumen' => 'DOKUMEN PENDUKUNG',
            'jatuh_tempo' => 'TGL. JATUH TEMPO',
            'komite' => 'PIC KOMITE DEWAN PENGAWAS',
            'hasil_reviu' => 'HASIL REVIU DEWAN PENGAWAS',
            'status' => 'STATUS',
        ];
    }

    private function pdfFieldLabels(): array
    {
        return [
            ...$this->reportFieldLabels(),
            'status' => 'STATUS TINDAK LANJUT',
        ];
    }

    private function mapFieldsForPdf(array $fields): array
    {
        $mapped = [];

        foreach ($fields as $field) {
            if ($field === 'pic_utama' || $field === 'pic_pendukung') {
                if (! in_array('pic_unit', $mapped, true)) {
                    $mapped[] = 'pic_unit';
                }

                continue;
            }

            if ($field === 'tanggapan' || $field === 'tindak_lanjut') {
                if (! in_array('tanggapan_tl', $mapped, true)) {
                    $mapped[] = 'tanggapan_tl';
                }

                continue;
            }

            $mapped[] = $field;
        }

        return array_values(array_unique($mapped));
    }

    public function cetakExcel(Request $request): BinaryFileResponse
    {
        $this->authorizedReportUser();
        $validated = $this->validateRegularReportRequest($request);
        $report = $this->reportRecords($validated);

        $selectedFields = [
            'surat',
            'id_butir',
            'isi_butir',
            'pic_utama',
            'pic_pendukung',
            'tanggapan',
            'tindak_lanjut',
            'deliverable',
            'dokumen',
            'jatuh_tempo',
            'komite',
            'hasil_reviu',
            'status',
        ];

        return Excel::download(
            new SnpReportExport($report['records'], $selectedFields, $this->reportFieldLabels(), archiveRows: $report['archiveRows']),
            'report-snp-dewas.xlsx'
        );
    }

    public function cetakExcelCustom(Request $request): BinaryFileResponse
    {
        $user = $this->authorizedReportUser();
        $data = $this->customReportData($this->validateCustomReportRequest($request), $user, pdf: false);

        return Excel::download(
            new SnpReportExport(
                $data['records'],
                $data['selectedFields'],
                $data['fieldLabels'],
                $data['tanggapanUnitKerjaIds'],
                $data['tindakLanjutUnitKerjaIds'],
                archiveRows: $data['archiveRows'],
                letterOptions: $data['letterOptions'],
                includeEmptyRecords: true,
            ),
            'report-snp-dewas-custom.xlsx'
        );
    }
}
