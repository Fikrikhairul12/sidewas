<?php

use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Services\SnpArchiveReport;
use App\Services\SnpReportColumns;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

require_once __DIR__.'/WorkflowTestSetup.php';

uses(TestCase::class);

function mixedReportWorksheet(TestResponse $response): Worksheet
{
    $binder = Cell::getValueBinder();
    Cell::setValueBinder(new DefaultValueBinder);
    try {
        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    } finally {
        Cell::setValueBinder($binder);
    }
}

beforeEach(function (): void {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
    (require database_path('migrations/2026_12_03_094640_create_snp_archive_tables.php'))->up();

    $viewer = workflowUser('viewer_snp');
    $this->actingAs($viewer);
    $this->activeButir = workflowButir('snp');
    $this->activeLetter = $this->activeButir->record;
    $this->archiveButirKey = (string) Str::uuid();
    $roundKey = (string) Str::uuid();
    $this->archive = SnpArsip::factory()->create([
        'nomor_surat' => 'ARS-42',
        'perihal_surat' => 'Perihal Surat Arsip Cakupan',
        'tanggal_surat' => '2022-06-29',
        'created_by' => $viewer->id,
        'butir' => [
            ['key' => $this->archiveButirKey, 'butir_snp' => 'Isi Butir Arsip Satu', 'unit_kerja_utama_id' => 1],
            ['key' => (string) Str::uuid(), 'butir_snp' => 'Isi Butir Arsip Dua'],
        ],
        'putaran' => [[
            'key' => $roundKey,
            'nomor_putaran' => 0,
            'batas' => '2022-07-18',
            'riwayat' => [
                $this->archiveButirKey => [
                    'isian' => [['key' => (string) Str::uuid(), 'unit_kerja_id' => 1, 'isi' => 'Tanggapan Unit Arsip']],
                    'kompilasi' => ['hasil_kompilasi' => 'Kompilasi Lama Arsip'],
                    'reviu' => ['hasil_review' => 'Hasil Reviu Arsip', 'status' => 'tindak_lanjut_sesuai'],
                ],
            ],
        ]],
        'berkas' => ['dokumen-surat' => ['path' => 'snp-arsip/arsip-surat.pdf', 'nama' => 'Arsip Surat.pdf']],
    ]);
});

test('the redesigned report page remains available only to roles with SNP report access', function (): void {
    $this->actingAs(workflowUser('viewer_kunjungan'))
        ->get(route('snp.report.index'))
        ->assertForbidden();

    $this->actingAs(workflowUser('viewer_snp'))
        ->get(route('snp.report.index'))
        ->assertOk()
        ->assertSee('Cetak Laporan SNP');
});

test('the report list, regular PDF and regular spreadsheet include active and archived letters with overlapping IDs', function (): void {
    expect($this->activeLetter->id)->toBe($this->archive->id);

    $index = route('snp.report.index');
    $archiveId = SnpArchiveReport::recordId($this->archive);
    $this->get($index)->assertOk()
        ->assertSee('SURAT-UJI-SNP')
        ->assertSee('ARS-42-SNP')
        ->assertSee('Arsip lama')
        ->assertSee('value="'.$archiveId.'"', false)
        ->assertSee('Isi Butir Arsip Satu')
        ->assertSee('Unit Uji');
    $this->get(route('snp.report.index', ['keyword' => 'ARS-42-SNP', 'unit_kerja_utama_id' => 1]))
        ->assertOk()->assertSee('ARS-42-SNP')->assertDontSee('SURAT-UJI-SNP');

    $selection = ['record_ids' => [$this->activeLetter->id, $archiveId]];
    $html = $this->post(route('snp.report.cetak'), $selection)->assertOk()->viewData('reportHtml');
    expect($html)->toContain('SURAT-UJI', 'Isi Butir Arsip Satu', 'Isi Butir Arsip Dua', 'Tanggapan Unit Arsip', 'Kompilasi Lama Arsip', 'Hasil Reviu Arsip', '18/07/2022', 'Surat.pdf', '/dokumen/dokumen-surat');

    $this->withoutExceptionHandling();
    $export = $this->post(route('snp.report.cetak-excel'), $selection)->assertDownload('report-snp-dewas.xlsx');
    $sheet = mixedReportWorksheet($export);
    expect(collect($sheet->toArray())->flatten()->map(strval(...))->implode(' '))
        ->toContain('SURAT-UJI', 'Isi Butir Arsip Satu', 'Isi Butir Arsip Dua', 'Tanggapan Unit Arsip', 'Hasil Reviu Arsip');

    $this->withExceptionHandling();
    $this->from($index)->post(route('snp.report.cetak'), ['all_records' => '1'])->assertSessionHasErrors('record_ids');
});

test('a custom report can select one archive item, group chosen letter details and count all items on its letter', function (): void {
    $archiveId = SnpArchiveReport::recordId($this->archive);
    $payload = [
        'record_ids' => [$archiveId],
        'butir_ids' => [$archiveId.':'.$this->archiveButirKey, $this->activeButir->id],
        'fields' => ['nomor_surat', 'tanggal_surat', 'jumlah_butir', 'isi_butir', 'tanggapan_unit'],
        'letter_date_format' => 'tahun',
        'group_letter_fields' => '1',
    ];

    $preview = $this->post(route('snp.report.cetak-custom'), $payload)->assertOk()
        ->assertSee('name="letter_date_format" value="tahun"', false)
        ->assertSee('name="group_letter_fields" value="1"', false);
    expect($preview->viewData('reportHtml'))
        ->toContain('NOMOR SURAT / TANGGAL SURAT', 'JUMLAH BUTIR', 'ARS-42', '2022', 'Isi Butir Arsip Satu', 'Tanggapan Unit Arsip')
        ->not->toContain('Perihal Surat Arsip Cakupan', '29/06/2022', 'Isi Butir Arsip Dua', 'Isi butir lama');

    $this->withoutExceptionHandling();
    $export = $this->post(route('snp.report.cetak-excel-custom'), $payload)->assertDownload('report-snp-dewas-custom.xlsx');
    $sheet = mixedReportWorksheet($export);
    expect($sheet->getCell('A1')->getValue())->toBe('NOMOR SURAT / TANGGAL SURAT')
        ->and($sheet->getCell('A2')->getValue())->toBe("ARS-42\n2022")
        ->and($sheet->getCell('B2')->getValue())->toBe(2)
        ->and($sheet->getCell('B2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and(collect($sheet->toArray())->flatten()->map(strval(...))->implode(' '))->not->toContain('Isi Butir Arsip Dua', 'Perihal Surat Arsip Cakupan');
});

test('all custom letters include the entire filter result and each letter appears once for letter-only columns', function (): void {
    foreach (range(1, 12) as $number) {
        SnpRecord::create(['nomor_surat' => 'CAKUPAN-'.$number, 'tanggal_surat' => '2023-01-20']);
    }
    $filters = ['keyword' => 'Cakupan'];
    $page = $this->get(route('snp.report.index', $filters))->assertOk();
    $records = $page->viewData('records');
    expect($records->total())->toBe(13)
        ->and($records->count())->toBe(10)
        ->and($records->nextPageUrl())->toContain('keyword=Cakupan')->not->toContain('per_page=');
    $page->assertSee('Gunakan semua 13 surat hasil filter');

    $secondPage = $this->get(route('snp.report.index', $filters + ['page' => 2, 'per_page' => 5]))->assertOk()->viewData('records');
    expect($secondPage->perPage())->toBe(10)
        ->and($secondPage->count())->toBe(3)
        ->and($secondPage->total())->toBe(13);

    $payload = [
        'all_records' => '1',
        'filters' => $filters,
        'fields' => ['tanggal_surat', 'jumlah_butir'],
        'letter_date_format' => 'bulan',
    ];
    $preview = $this->post(route('snp.report.cetak-custom'), $payload)->assertOk()
        ->assertSee('name="all_records" value="1"', false)
        ->assertSee('name="filters[keyword]" value="Cakupan"', false);
    $html = $preview->viewData('reportHtml');
    expect(substr_count($html, 'data-report-butir='))->toBe(13)
        ->and($html)->toContain('Juni', 'Januari')
        ->not->toContain('ARS-42', 'SURAT-UJI', 'Belum tersedia bahan proses resmi');
    $pdf = $this->post(route('snp.report.download-custom'), $payload)->assertDownload('report-snp-dewas-custom.pdf');
    expect($pdf->getContent())->toStartWith('%PDF-');

    $this->withoutExceptionHandling();
    $export = $this->post(route('snp.report.cetak-excel-custom'), $payload)->assertDownload('report-snp-dewas-custom.xlsx');
    $sheet = mixedReportWorksheet($export);
    expect($sheet->getHighestDataRow())->toBe(14)
        ->and(collect($sheet->rangeToArray('A2:B14', formatData: false))->where(fn (array $row): bool => $row === ['Juni', 2])->count())->toBe(1);
});

test('letter dates can show the full date, day, month or year, including for archives', function (): void {
    foreach (['lengkap' => '29/06/2022', 'tanggal' => '29', 'bulan' => 'Juni', 'tahun' => '2022'] as $format => $value) {
        expect(SnpReportColumns::values($this->archive, ['dateFormat' => $format])['tanggal_surat'])->toBe($value);
    }
});

test('the compilation PDF keeps archived history alongside active SNP letters', function (): void {
    (require database_path('migrations/2026_12_03_114520_add_independent_snp_butir_workflow.php'))->up();

    $html = $this->post(route('snp.report.cetak'), [
        'record_ids' => [$this->activeLetter->id, SnpArchiveReport::recordId($this->archive)],
    ])->assertOk()->viewData('reportHtml');

    expect($html)->toContain('Seluruh Kompilasi', 'SURAT-UJI', 'ARS-42', 'Hasil Reviu Arsip', 'Kompilasi Lama Arsip');
});
