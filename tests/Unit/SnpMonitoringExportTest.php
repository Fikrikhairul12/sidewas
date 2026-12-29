<?php

use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function (): void {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
    $this->actingAs(workflowUser('viewer_snp'));
});

function readMonitoringExport(TestResponse $response, string $filename): Spreadsheet
{
    $response->assertOk()->assertDownload($filename)
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    return readMonitoringWorkbook($response->streamedContent());
}

function readMonitoringWorkbook(string $contents): Spreadsheet
{
    $path = tempnam(sys_get_temp_dir(), 'snp-monitoring-');
    $binder = Cell::getValueBinder();
    Cell::setValueBinder(new DefaultValueBinder);

    try {
        file_put_contents($path, $contents);

        return (new Xlsx)->load($path);
    } finally {
        Cell::setValueBinder($binder);
        unlink($path);
    }
}

function monitoringReportFixtures(): void
{
    (require database_path('migrations/2026_12_03_094640_create_snp_archive_tables.php'))->up();
    DB::table('tb_unit_kerja')->where('id', 1)->update(['kode_unit' => 'SDM']);
    DB::table('tb_unit_kerja')->insert(['id' => 2, 'direktorat_id' => 1, 'kode_unit' => 'OP', 'nama_unit' => 'Operasional']);
    DB::table('tb_komite')->where('id', 1)->update(['kode_komite' => 'KPKB']);

    $letter = SnpRecord::create([
        'nomor_surat' => 'SURAT-2026', 'tanggal_surat' => '2026-11-20', 'perihal_surat' => 'Evaluasi pelaksanaan program',
        'jth_tempo' => '2026-12-21', 'dokumen' => 'snp/surat.pdf', 'dokumen_memo' => 'snp/memo.pdf',
    ]);
    $first = $letter->butirSnp()->create(['butir_snp' => 'Tetapkan rencana tindak lanjut.']);
    $lead = $first->butirPics()->create(['jenis_pic' => 'utama', 'unit_kerja_id' => 1]);
    $first->butirPics()->create(['jenis_pic' => 'pendukung', 'unit_kerja_id' => 2]);
    $first->butirPics()->create(['jenis_pic' => 'komite', 'komite_id' => 1]);
    $first->tanggapanUnit()->create([
        'tanggapan' => 'Direksi menyusun rencana.', 'butir_pic_id' => $lead->id, 'unit_kerja_id' => 1,
        'deliverables' => 'Rencana kegiatan', 'nomor_surat_direksi' => 'DIR/12/2026',
        'tanggal_surat_direksi' => '2026-11-25', 'dokumen' => 'snp/tanggapan.pdf',
    ]);
    $first->reviews()->create(['hasil_review' => 'Rencana perlu dilengkapi.', 'status' => 'tindak_lanjut_belum_sesuai']);
    $second = $letter->butirSnp()->create(['butir_snp' => 'Pantau pelaksanaan program.']);
    $second->butirPics()->create(['jenis_pic' => 'utama', 'unit_kerja_id' => 2]);
    $second->butirPics()->create(['jenis_pic' => 'komite', 'komite_id' => 1]);

    SnpRecord::create(['nomor_surat' => 'SURAT-DRAFT-2021', 'tanggal_surat' => '2021-06-30', 'perihal_surat' => 'Surat dalam draft']);
    SnpRecord::create(['nomor_surat' => 'SURAT-TANPA-TANGGAL', 'perihal_surat' => 'Tanggal belum dicatat']);
    $key = Str::uuid()->toString();
    SnpArsip::factory()->create([
        'nomor_surat' => 'ARSIP-2024', 'perihal_surat' => 'Evaluasi pengawasan periode sebelumnya', 'tanggal_surat' => '2024-03-22',
        'butir' => [['key' => $key, 'butir_snp' => 'Butir dari arsip.', 'unit_kerja_utama_id' => 1]],
        'putaran' => [[
            'key' => Str::uuid()->toString(), 'butir_key' => $key, 'nomor_putaran' => 0, 'batas' => '2024-04-05',
            'riwayat' => [$key => ['reviu' => ['status' => 'tindak_lanjut_sesuai', 'hasil_review' => 'Riwayat reviu lengkap.']]],
        ]],
    ]);
}

test('Cetak Laporan offers monitoring for all years and available surat years independently of the report filters', function (): void {
    monitoringReportFixtures();
    $response = $this->get(route('snp.report.index', ['keyword' => 'tidak akan cocok']))->assertOk()
        ->assertSee('Unduh Monitoring')->assertSee('Semua tahun')
        ->assertSee(route('snp.report.monitoring'));
    expect($response->viewData('monitoringYears'))->toBe([2026, 2024, 2021]);
});

test('monitoring download exports the two template sheets and all the butir in the selected year', function (): void {
    monitoringReportFixtures();
    $book = readMonitoringExport(
        $this->get(route('snp.report.monitoring', ['tahun' => 2026, 'page' => 9, 'keyword' => 'tidak akan cocok'])),
        'monitoring-snp-2026.xlsx'
    );
    expect($book->getSheetNames())->toBe(['Monitoring', 'SNP Detil']);
    $monitoring = $book->getSheet(0);
    $detail = $book->getSheet(1);

    expect($monitoring->rangeToArray('A1:M1')[0])->toBe([
        'No', 'Tahun', 'Surat Dewan Pengawas', 'Butir', 'Detail SNP', 'Komite PIC', 'Unit Kerja TL',
        'Memo ke Unit Kerja (by SBD)', 'Memo Reminder ke Unit Kerja (by SDW)', 'Surat Direktur Utama (SBD)',
        'Memo Reminder ke Komite (by SDW)', 'Tindak Lanjut Dewan Pengawas (SDW)', 'Status',
    ])->and($detail->rangeToArray('A1:O1')[0])->toBe([
        'NO', 'NOMOR SURAT', 'TANGGAL & PERIHAL SURAT', 'ID BUTIR SNP', 'ISI BUTIR SNP', 'KOMITE',
        'PIC UNIT KERJA UTAMA', 'PIC UNIT KERJA PENDUKUNG', 'TANGGAPAN DIREKSI', 'Timeline',
        'DELIVERABLE', 'DOKUMEN PENDUKUNG', 'REVIU DEWAS', 'TGL. JATUH TEMPO', 'STATUS',
    ])->and($monitoring->getHighestDataRow())->toBe(3)
        ->and($monitoring->getHighestDataColumn())->toBe('M')
        ->and($detail->getHighestDataRow())->toBe(3)
        ->and($detail->getHighestDataColumn())->toBe('O')
        ->and($monitoring->getFreezePane())->toBe('G2')
        ->and($detail->getFreezePane())->toBe('F2')
        ->and($monitoring->getStyle('A1')->getFill()->getStartColor()->getRGB())->toBe('FFF2CC')
        ->and($detail->getStyle('A1')->getFill()->getStartColor()->getRGB())->toBe('FFE599')
        ->and($monitoring->getMergeCells())->toHaveKey('C2:C3')
        ->and($detail->getMergeCells())->toHaveKey('A2:A3')
        ->and($monitoring->getStyle('A2')->getAlignment()->getVertical())->toBe(Alignment::VERTICAL_TOP)
        ->and($monitoring->getStyle('A2')->getAlignment()->getHorizontal())->toBe(Alignment::HORIZONTAL_CENTER)
        ->and($detail->getStyle('A2')->getAlignment()->getVertical())->toBe(Alignment::VERTICAL_TOP)
        ->and($detail->getStyle('A2')->getAlignment()->getHorizontal())->toBe(Alignment::HORIZONTAL_CENTER)
        ->and($monitoring->getCell('B2')->getValue())->toBe(2026)
        ->and($monitoring->getCell('D2')->getValue())->toBe('01')
        ->and($monitoring->getCell('H2')->getValue())->toBe('memo.pdf')
        ->and((string) $monitoring->getCell('I2')->getValue())->toBe('')
        ->and($monitoring->getCell('J2')->getValue())->toContain('DIR/12/2026')
        ->and($detail->getCell('F2')->getValue())->toBe('KPKB')
        ->and($detail->getCell('G2')->getValue())->toBe('SDM')
        ->and($detail->getCell('H2')->getValue())->toBe('OP')
        ->and($detail->getCell('I2')->getValue())->toContain('Direksi menyusun rencana.')
        ->and($detail->getCell('K2')->getValue())->toBe('Rencana kegiatan')
        ->and($detail->getCell('L2')->getValue())->toContain('surat.pdf', 'tanggapan.pdf')
        ->and($detail->getCell('M2')->getValue())->toContain('Rencana perlu dilengkapi.')
        ->and($detail->getCell('N2')->getFormattedValue())->toBe('21/12/2026')
        ->and($detail->getStyle('N2')->getNumberFormat()->getFormatCode())->toBe('dd/mm/yyyy')
        ->and($detail->getCell('N2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($detail->getCell('G3')->getValue())->toBe('OP')
        ->and((string) $detail->getCell('I3')->getValue())->toBe('')
        ->and($detail->getCell('O3')->getValue())->toBe('Belum Ditanggapi');
});

test('monitoring all years includes draft, undated, and archived letters', function (): void {
    monitoringReportFixtures();
    $book = readMonitoringExport($this->get(route('snp.report.monitoring', ['tahun' => ''])), 'monitoring-snp-semua-tahun.xlsx');
    $monitoring = $book->getSheetByName('Monitoring');
    $detail = $book->getSheetByName('SNP Detil');
    expect($monitoring->getHighestDataRow())->toBe(6)
        ->and(collect($monitoring->rangeToArray('C2:C6'))->flatten()->filter()->all())
        ->toEqual([0 => 'SURAT-2026', 2 => 'ARSIP-2024', 3 => 'SURAT-DRAFT-2021', 4 => 'SURAT-TANPA-TANGGAL'])
        ->and($detail->getCell('M4')->getValue())->toContain('Riwayat reviu lengkap.')
        ->and($detail->getCell('N4')->getFormattedValue())->toBe('05/04/2024')
        ->and($detail->getCell('O4')->getValue())->toBe('Selesai')
        ->and((string) $monitoring->getCell('B6')->getValue())->toBe('');
});

test('monitoring matches the template widths and fits rows while coloring detail by surat', function (): void {
    $letter = SnpRecord::create(['nomor_surat' => 'SURAT-UTAMA', 'tanggal_surat' => '2026-12-20']);
    $letter->butirSnp()->create(['butir_snp' => 'Pantau hasil.']);
    $letter->butirSnp()->create(['butir_snp' => str_repeat('Penyelarasan rencana tindak lanjut. ', 16)]);
    foreach (range(1, 6) as $index) {
        SnpRecord::create(['nomor_surat' => 'SURAT-'.$index, 'tanggal_surat' => '2026-11-20']);
    }

    $book = readMonitoringExport($this->get(route('snp.report.monitoring')), 'monitoring-snp-semua-tahun.xlsx');
    $statusChoices = '"Selesai,Reviu Dewas,Kompilasi,TL Direksi,Tidak dapat ditindaklanjuti,Belum Ditanggapi,Draft"';
    foreach ([
        'Monitoring' => [3.88, 7.75, 14.75, 7.0, 72.0, 9.75, 13.5, 35.63, 29.0, 44.75, 39.63, 31.5, 24.0],
        'SNP Detil' => [4.0, 14.88, 16.88, 13.13, 41.75, 11.25, 21.88, 22.38, 76.5, 18.75, 39.63, 24.5, 62.38, 29.0, 23.63],
    ] as $name => $widths) {
        $sheet = $book->getSheetByName($name);
        $actualWidths = array_map(fn (int $column): float => $sheet->getColumnDimensionByColumn($column)->getWidth(), range(1, count($widths)));
        $firstFill = $sheet->getStyle('E2')->getFill()->getStartColor()->getRGB();
        $statusCell = $name === 'Monitoring' ? 'M2' : 'O2';

        expect($actualWidths)->toBe($widths)
            ->and($sheet->getRowDimension(3)->getRowHeight())->toBeGreaterThan($sheet->getRowDimension(2)->getRowHeight())
            ->and($sheet->getStyle('E3')->getFill()->getStartColor()->getRGB())->toBe($firstFill)
            ->and($sheet->getDataValidation($statusCell)->getFormula1())->toBe($statusChoices);
    }

    $monitoring = $book->getSheetByName('Monitoring');
    $detail = $book->getSheetByName('SNP Detil');
    $monitoringFills = array_map(fn (int $row): string => $monitoring->getStyle('E'.$row)->getFill()->getStartColor()->getRGB(), range(2, 9));
    $detailFills = array_map(fn (int $row): string => $detail->getStyle('E'.$row)->getFill()->getStartColor()->getRGB(), [2, ...range(4, 9)]);
    expect(array_values(array_unique($monitoringFills)))->toBe(['E8F0FE'])
        ->and(array_unique($detailFills))->toHaveCount(7);
});

test('monitoring stores report text as text and keeps long fields in the two report sheets', function (): void {
    $letter = SnpRecord::create(['nomor_surat' => 'SURAT-LONG', 'tanggal_surat' => '2026-04-05']);
    $body = '=1+1 '.str_repeat('Isi butir panjang. ', 1900);
    $letter->butirSnp()->create(['butir_snp' => $body]);
    $book = readMonitoringExport($this->get(route('snp.report.monitoring')), 'monitoring-snp-semua-tahun.xlsx');
    expect($book->getSheetNames())->toBe(['Monitoring', 'SNP Detil']);
    foreach ($book->getAllSheets() as $sheet) {
        expect($sheet->getCell('E2')->getDataType())->toBe(DataType::TYPE_STRING)
            ->and(collect($sheet->rangeToArray('E2:E4'))->flatten()->implode(''))->toBe($body);
    }
});

test('monitoring export validates the year and uses SNP report permissions', function (): void {
    $this->getJson(route('snp.report.monitoring', ['tahun' => 'sembarang']))->assertUnprocessable()
        ->assertJsonValidationErrors('tahun');
    $this->actingAs(User::factory()->create())->get(route('snp.report.monitoring'))->assertForbidden();
});

function configureMonitoringDriveBackup(string $folderId = 'backup-folder'): void
{
    config(['services.snp_monitoring_drive' => [
        'folder_id' => $folderId,
        'client_id' => 'backup-client',
        'client_secret' => 'backup-secret',
        'refresh_token' => 'backup-refresh-token',
    ]]);

    Http::preventStrayRequests();
}

function scheduledMonitoringDriveBackup(): Event
{
    return collect(app(Schedule::class)->events())
        ->sole(fn (Event $event): bool => $event->getSummaryForDisplay() === 'snp:backup-monitoring-drive');
}

test('the scheduled monitoring drive backup sends the all-years Excel for the Jakarta hour', function (bool $confirmed, string $utcTime, string $jakartaHour): void {
    monitoringReportFixtures();
    $this->travelTo(CarbonImmutable::parse($utcTime, 'UTC'));

    $folderId = 'backup-folder';
    $filename = 'monitoring-snp-semua-tahun-'.$jakartaHour.'.xlsx';
    $sessionUrl = 'https://www.googleapis.com/upload/drive/v3/files?upload_id=backup-session';
    configureMonitoringDriveBackup($folderId);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'backup-access-token']),
        'https://www.googleapis.com/drive/v3/files*' => Http::response(['files' => []]),
        $sessionUrl => fn (Request $request) => Http::response([
            'id' => 'backup-file',
            'name' => $filename,
            'parents' => [$folderId],
            'size' => (string) ($confirmed ? strlen($request->body()) : 1),
        ]),
        'https://www.googleapis.com/upload/drive/v3/files*' => Http::response('', 200, ['Location' => $sessionUrl]),
    ]);

    $event = scheduledMonitoringDriveBackup();

    expect($event->isDue(app()))->toBeTrue();
    $event->run(app());

    $message = $confirmed
        ? $filename.' berhasil diunggah ke Google Drive.'
        : 'Google Drive belum mengonfirmasi isi dan lokasi cadangan.';
    expect($event->exitCode)->toBe($confirmed ? Command::SUCCESS : Command::FAILURE)
        ->and(Artisan::output())->toContain($message);

    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'backup-refresh-token');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), 'uploadType=resumable') && $request['name'] === $filename
        && $request['parents'] === [$folderId] && $request->hasHeader('Authorization', 'Bearer backup-access-token'));

    $upload = Http::recorded(fn (Request $request): bool => $request->method() === 'PUT' && $request->url() === $sessionUrl)->sole()[0];
    expect($upload->hasHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'))->toBeTrue();

    $book = readMonitoringWorkbook($upload->body());
    expect($book->getSheetNames())->toBe(['Monitoring', 'SNP Detil'])
        ->and(collect($book->getSheetByName('Monitoring')->rangeToArray('C2:C6'))->flatten()->filter()->all())
        ->toEqual([0 => 'SURAT-2026', 2 => 'ARSIP-2024', 3 => 'SURAT-DRAFT-2021', 4 => 'SURAT-TANPA-TANGGAL']);
})->with([
    'Drive confirms the first day' => [true, '2026-12-21 18:00:00', '2026-12-22-01-00'],
    'Drive confirms the next day' => [true, '2026-12-22 18:00:00', '2026-12-23-01-00'],
    'Drive returns a different size' => [false, '2026-12-21 18:00:00', '2026-12-22-01-00'],
]);

test('the monitoring drive backup skips an hour already backed up to the destination folder', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:42:00', 'UTC'));
    $filename = 'monitoring-snp-semua-tahun-2026-12-22-01-00.xlsx';
    configureMonitoringDriveBackup();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'backup-access-token']),
        'https://www.googleapis.com/drive/v3/files*' => Http::response(['files' => [['id' => 'already-backed-up']]]),
    ]);

    $this->artisan('snp:backup-monitoring-drive')
        ->expectsOutput($filename.' sudah tersedia di Google Drive.')
        ->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_contains(urldecode($request->url()), "'backup-folder' in parents and name = '{$filename}' and trashed = false"));
});

test('a scheduled monitoring backup recovers an interrupted transfer using the same Drive session', function (bool $completed): void {
    monitoringReportFixtures();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00:00', 'UTC'));
    configureMonitoringDriveBackup();
    Sleep::fake();

    $filename = 'monitoring-snp-semua-tahun-2026-12-22-01-00.xlsx';
    $sessionUrl = 'https://www.googleapis.com/upload/drive/v3/files?upload_id=interrupted-session';
    $sessionRequests = [];
    $lostConnection = Http::failedConnection('cURL error 28: connection timed out');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::sequence()
            ->pushFailedConnection('cURL error 28: connection timed out')
            ->push(['access_token' => 'backup-access-token']),
        'https://www.googleapis.com/drive/v3/files*' => Http::response(['files' => []]),
        'https://www.googleapis.com/upload/drive/v3/files?uploadType=*' => Http::response('', 200, ['Location' => $sessionUrl]),
        $sessionUrl => function (Request $request) use ($filename, $completed, $lostConnection, &$sessionRequests) {
            $sessionRequests[] = $request;
            $attempt = count($sessionRequests);
            if ($attempt === 1) {
                return $lostConnection($request);
            }

            if ($attempt === 2 && ! $completed) {
                return Http::response('', 308, ['Range' => 'bytes=0-15']);
            }

            return Http::response([
                'id' => 'backup-file',
                'name' => $filename,
                'parents' => ['backup-folder'],
                'size' => (string) strlen($sessionRequests[0]->body()),
            ]);
        },
    ]);

    $event = scheduledMonitoringDriveBackup();
    expect($event->isDue(app()))->toBeTrue();
    $event->run(app());

    expect($event->exitCode)->toBe(Command::SUCCESS)
        ->and($sessionRequests)->toHaveCount($completed ? 2 : 3);
    $workbook = $sessionRequests[0]->body();
    $size = strlen($workbook);
    $statusRequest = $sessionRequests[1];
    expect($statusRequest->body())->toBe('')
        ->and($statusRequest->hasHeader('Content-Range', "bytes */{$size}"))->toBeTrue();

    if (! $completed) {
        $lastByte = $size - 1;
        expect($sessionRequests[2]->hasHeader('Content-Range', "bytes 16-{$lastByte}/{$size}"))->toBeTrue()
            ->and($sessionRequests[2]->body())->toBe(substr($workbook, 16));
    }

    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), 'uploadType=resumable')))->toHaveCount(1);
})->with([
    'Drive has only part of the Excel file' => false,
    'Drive already completed the Excel file' => true,
]);

test('persistent Drive connection failures are retried and log the failed stage and cURL number', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00:00', 'UTC'));
    configureMonitoringDriveBackup();
    Sleep::fake();
    Log::spy();

    $attempts = 0;
    $lostConnection = Http::failedConnection('cURL error 28: connection timed out');
    Http::fake([
        'https://oauth2.googleapis.com/token' => function (Request $request) use (&$attempts, $lostConnection) {
            $attempts++;

            return $lostConnection($request);
        },
    ]);

    $event = scheduledMonitoringDriveBackup();
    $event->run(app());

    expect($attempts)->toBe(3)
        ->and($event->exitCode)->toBe(Command::FAILURE);
    Log::shouldHaveReceived('error')->once()->with('Cadangan Monitoring SNP gagal.', [
        'filename' => 'monitoring-snp-semua-tahun-2026-12-22-01-00.xlsx',
        'reason' => 'Koneksi ke Google Drive gagal.',
        'stage' => 'oauth_token',
        'curl_errno' => 28,
    ]);
});

test('the monitoring drive backup is scheduled daily at 01:00 Jakarta time for a configured folder', function (): void {
    $event = scheduledMonitoringDriveBackup();

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->expression)->toBe('0 1 * * *')
        ->and($event->timezone)->toBe('Asia/Jakarta');

    $this->travelTo(CarbonImmutable::parse('2026-12-21 17:59:00', 'UTC'));
    expect($event->isDue(app()))->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00:00', 'UTC'));
    expect($event->isDue(app()))->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-12-21 19:00:00', 'UTC'));
    expect($event->isDue(app()))->toBeFalse();

    config(['services.snp_monitoring_drive.folder_id' => null]);
    expect($event->filtersPass(app()))->toBeFalse();

    config(['services.snp_monitoring_drive.folder_id' => 'backup-folder']);
    expect($event->filtersPass(app()))->toBeTrue();
});
