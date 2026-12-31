<?php

use App\Models\SnpArsip;
use App\Models\SnpRecord;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function (): void {
    setUpWorkflowTestDatabase();
    (require database_path('migrations/2026_12_03_114520_add_independent_snp_butir_workflow.php'))->up();
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-18 09:00:00', 'Asia/Jakarta'));
});

function perekamanTestLetters(int $count): void
{
    SnpRecord::query()->insert(collect(range(1, $count))->map(fn (int $number) => [
        'id_snp' => 'SNP/KP/'.$number.'-SNP',
        'nomor_surat' => 'SNP/KP/'.$number,
        'tanggal_surat' => '2026-12-04',
        'perihal_surat' => 'Pelaporan hasil pengawasan dan tindak lanjut',
        'status' => 'draft',
        'created_at' => '2026-12-04 09:00:00',
    ])->all());
}

test('Perekaman limits and filters each page of surat on the server', function (bool $withArchive): void {
    $this->withoutVite()->actingAs(workflowUser('viewer_snp'));
    perekamanTestLetters(55);
    if ($withArchive) {
        (require database_path('migrations/2026_12_03_094640_create_snp_archive_tables.php'))->up();
        SnpArsip::factory()->create([
            'nomor_surat' => 'SNP/ARSIP/2019', 'perihal_surat' => 'Pelaporan hasil pengawasan 2019',
        ]);
    }

    $total = $withArchive ? 56 : 55;
    foreach ([[null, 10], [5, 5], [10, 10], [25, 25], [50, 50], [2, 10], [51, 10]] as [$requested, $expected]) {
        $options = $requested === null ? [] : ['per_page' => $requested];
        $response = $this->get(route('snp.perekaman', $options))->assertOk();
        $page = $response->viewData('records');

        expect($page->perPage())->toBe($expected)
            ->and($page->count())->toBe($expected)
            ->and($page->total())->toBe($total)
            ->and($page->nextPageUrl())->toContain('per_page='.$expected)
            ->and($response->getContent())->toContain('1–'.$expected.' dari '.$total.' surat');
    }

    $filters = ['keyword' => 'hasil pengawasan', 'tanggal_mulai' => '2026-12-01', 'status' => 'draft', 'per_page' => 5];
    $pageOne = $this->get(route('snp.perekaman', $filters))->assertOk()->viewData('records');
    $secondResponse = $this->get($pageOne->nextPageUrl())->assertOk()
        ->assertSee('6–10 dari 55 surat')
        ->assertSee('data-snp-surat-filter-remove="status"', false);
    $pageTwo = $secondResponse->viewData('records');

    expect($pageTwo->pluck('nomor_surat')->all())->toBe(['SNP/KP/50', 'SNP/KP/49', 'SNP/KP/48', 'SNP/KP/47', 'SNP/KP/46'])
        ->and($pageTwo->previousPageUrl())->toContain('keyword=hasil%20pengawasan', 'status=draft', 'per_page=5');
})->with(['tanpa arsip' => false, 'dengan arsip' => true]);

function perekamanTestLetter(): SnpRecord
{
    $db = DB::connection('mysql_snp');
    $db->table('tb_cluster')->insert([
        ['id' => 1, 'nama_cluster' => 'Organisasi dan SDM', 'status' => 'active'],
        ['id' => 2, 'nama_cluster' => 'Keuangan', 'status' => 'active'],
    ]);
    $db->table('tb_sub_cluster')->insert([
        ['id' => 1, 'cluster_id' => 1, 'nama_sub_cluster' => 'Pengelolaan SDM', 'status' => 'active'],
        ['id' => 2, 'cluster_id' => 2, 'nama_sub_cluster' => 'Anggaran', 'status' => 'active'],
    ]);
    DB::table('tb_unit_kerja')->insert(['id' => 2, 'direktorat_id' => 1, 'kode_unit' => 'OP', 'nama_unit' => 'Operasional Layanan']);
    DB::table('tb_unit_kerja')->where('id', 1)->update(['kode_unit' => 'SDM', 'nama_unit' => 'Pengelolaan SDM']);
    DB::table('tb_komite')->where('id', 1)->update(['kode_komite' => 'KPKB', 'nama_komite' => 'Komite Pengawasan Kinerja Badan']);

    $record = SnpRecord::create([
        'nomor_surat' => 'B/203/PENGAWASAN/2026',
        'tanggal_surat' => '2026-12-02',
        'periode_dewas' => '2026-2031',
        'perihal_surat' => 'Evaluasi kebijakan penempatan karyawan dan tindak lanjut rekomendasi pengawasan',
        'cluster_id' => 1,
        'sub_cluster_id' => 1,
        'dokumen' => 'snp/surat-evaluasi.pdf',
        'dokumen_memo' => 'snp/memo-evaluasi.pdf',
        'created_by' => request()->user()?->id,
    ]);
    foreach ([
        'Mengevaluasi kriteria penempatan karyawan pada unit kerja daerah.',
        'Meninjau masa penempatan berdasarkan laporan unit kerja.',
        'Menyampaikan hasil evaluasi kepada Dewan Pengawas.',
        'Mencatat perkembangan setiap rekomendasi pengawasan.',
    ] as $recommendation) {
        $butir = $record->butirSnp()->create(['butir_snp' => $recommendation]);
        $butir->butirPics()->create(['jenis_pic' => 'utama', 'unit_kerja_id' => 1]);
        $butir->butirPics()->create(['jenis_pic' => 'pendukung', 'unit_kerja_id' => 2]);
        $butir->butirPics()->create(['jenis_pic' => 'komite', 'komite_id' => 1]);
    }
    Storage::disk('public')->put($record->dokumen, 'dokumen');
    Storage::disk('public')->put($record->dokumen_memo, 'memo');

    return $record->fresh();
}

test('Perekaman keeps viewing and downloads available while applying the existing write permissions', function (): void {
    $this->withoutVite()->actingAs(workflowUser('admin_snp'));
    $record = perekamanTestLetter();
    $route = route('snp.perekaman');
    $this->get($route)->assertOk()
        ->assertSee('data-perekaman-detail', false)->assertSee('data-perekaman-edit', false)
        ->assertSee('data-perekaman-add-butir', false)->assertSee('data-perekaman-delete', false);

    $view = $this->actingAs(workflowUser('viewer_snp'))->get($route)->assertOk()
        ->assertSee('data-perekaman-detail', false)->assertDontSee('data-perekaman-edit', false)
        ->assertDontSee('data-perekaman-add-butir', false)->assertDontSee('data-perekaman-delete', false)
        ->assertDontSee('Tambah Perekaman');

    $html = new DOMDocument;
    $html->loadHTML($view->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($html);
    $card = '//details[@data-snp-jenis="aktif"]';
    expect($xpath->evaluate('count('.$card.')'))->toBe(1.0)
        ->and($xpath->evaluate('count('.$card.'[@open])'))->toBe(0.0)
        ->and($xpath->evaluate('count('.$card.'/summary//a | '.$card.'/summary//button)'))->toBe(0.0)
        ->and($view->getContent())->toContain('4</strong> butir', '+1 butir lainnya di Detail', 'OP - Operasional Layanan');

    $disk = Storage::disk('public');
    $disk->copy($record->dokumen, 'app/public/'.$record->dokumen);
    $disk->copy($record->dokumen_memo, 'app/public/'.$record->dokumen_memo);
    $originalStorage = storage_path();
    $this->app->useStoragePath($disk->path(''));
    try {
        $this->get(route('snp.perekaman.dokumen', $record))->assertOk()->assertDownload('surat-evaluasi.pdf');
        $this->get(route('snp.perekaman.dokumen-memo', $record))->assertOk()->assertDownload('memo-evaluasi.pdf');
    } finally {
        $this->app->useStoragePath($originalStorage);
    }
    $this->post(route('snp.perekaman.store'))->assertForbidden();
    $this->post(route('snp.perekaman.butir.store', $record))->assertForbidden();
    $this->patch(route('snp.perekaman.update', $record))->assertForbidden();
    $this->delete(route('snp.perekaman.destroy.request', $record))->assertForbidden();
});

test('Perekaman matches the SNP toolbar and keeps cards and actions usable across viewport sizes', function (): void {
    app(Vite::class)->useHotFile(storage_path('framework/testing/perekaman-vite.hot'));
    $this->app['url']->forceRootUrl('http://127.0.0.1');
    $admin = workflowUser('super_admin');
    $admin->update(['name' => 'Sekretariat Dewan Pengawas']);
    $this->actingAs($admin);
    perekamanTestLetters(12);
    $record = perekamanTestLetter();
    $this->travel(12)->days();

    (require database_path('migrations/2026_12_03_094640_create_snp_archive_tables.php'))->up();
    SnpArsip::factory()->create([
        'nomor_surat' => 'B/68/ARSIP/2022',
        'perihal_surat' => 'Kajian pelaksanaan program dan evaluasi pengawasan',
        'tanggal_surat' => '2022-06-23',
        'created_at' => '2026-12-11 08:00:00',
        'butir' => [['key' => Str::uuid()->toString(), 'butir_snp' => 'Meninjau pelaksanaan program.']],
    ]);

    $paths = [
        '/?jenis_rapat=snp' => route('dashboard', ['jenis_rapat' => 'snp']),
        '/snp/dashboard' => route('snp.dashboard'),
        '/snp/tanggapan' => route('snp.tanggapan.index'),
        '/snp/perekaman' => route('snp.perekaman'),
    ];
    foreach ([
        ['per_page' => 10],
        ['per_page' => 10, 'page' => 2],
        ['per_page' => 5],
        ['keyword' => 'evaluasi', 'cluster_id' => 1, 'per_page' => 10],
        ['keyword' => 'evaluasi', 'per_page' => 10],
        ['keyword' => 'tidak ada hasil', 'per_page' => 10],
        ['keyword' => 'evaluasi', 'cluster_id' => 1, 'sub_cluster_id' => 1, 'per_page' => 10],
    ] as $query) {
        $url = route('snp.perekaman', $query);
        $paths[Str::after($url, 'http://127.0.0.1')] = $url;
    }
    $pages = [];
    foreach ($paths as $path => $url) {
        $pages[$path] = $this->get($url)->assertOk()->getContent();
    }

    $formLookups = [
        '/snp/perekaman/tenggat?tanggal_surat=2027-01-04' => $this->getJson(route('snp.perekaman.tenggat', ['tanggal_surat' => '2027-01-04']))->assertOk()->json(),
        '/snp/perekaman/penerima-notifikasi' => $this->getJson(route('snp.perekaman.penerima-notifikasi'))->assertOk()->json(),
    ];
    $process = new Process(['node', base_path('tests/Unit/SnpPerekaman.browser.mjs')], base_path());
    $process->setInput(json_encode(['pages' => $pages, 'recordId' => $record->id, 'formLookups' => $formLookups], JSON_THROW_ON_ERROR));
    $process->setTimeout(75)->run();
    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});
