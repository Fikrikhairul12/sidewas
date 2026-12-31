<?php

use App\Models\SnpReview;
use App\Services\SnpButirContent;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function () {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
});

test('Kompilasi dan Reviu menampilkan semua butir satu surat dalam satu halaman', function (bool $withRounds) {
    config(['sidewas.alur_revisi_enabled' => $withRounds, 'sidewas.reviu_putaran_enabled' => $withRounds]);
    $this->actingAs(workflowUser('super_admin'));

    $first = workflowButir('snp');
    $first->record->update(['perihal_surat' => 'Pembahasan pengawasan']);
    $sibling = $first->record->butirSnp()->create(['butir_snp' => 'Butir tambahan satu surat']);
    $records = collect([$first, $sibling]);
    for ($index = 0; $index < 10; $index++) {
        $records->push(workflowButir('snp'));
    }
    foreach ($records as $butir) {
        SnpReview::query()->insert([
            'id_butir_snp' => $butir->id_butir_snp,
            'komite_id' => 1,
            'tahap_review' => 'tanggapan',
            'status' => 'belum_ditanggapi',
            'created_at' => now(),
        ]);
    }

    foreach (['kompilasi' => $withRounds ? 'butirs' : 'kompilasiItems', 'reviu' => 'reviews'] as $page => $viewKey) {
        $route = 'snp.'.$page.'.index';
        $result = $this->get(route($route))->assertOk()->assertSee('Surat per halaman')
            ->assertSee('data-snp-surat-total>11', false)->assertSee('aria-current="page"', false);
        $letters = $result->viewData($viewKey);
        expect($letters->count())->toBe(10)->and($letters->total())->toBe(11);

        $result = $this->get($letters->nextPageUrl())->assertOk();
        $group = $result->viewData($viewKey)->first();
        expect($group['record']->id_snp)->toBe($first->id_snp)
            ->and($group['butirCount'])->toBe(2);
        $result->assertSee($first->id_butir_snp)->assertSee($sibling->id_butir_snp);

        $result = $this->get(route($route, ['keyword' => 'Pembahasan pengawasan', 'per_page' => 25]))->assertOk();
        $letters = $result->viewData($viewKey);
        expect($letters->perPage())->toBe(25)
            ->and($letters->total())->toBe(1)
            ->and($letters->first()['butirCount'])->toBe(2)
            ->and($letters->first()['items'])->toHaveCount(2);
    }
})->with(['alur putaran' => true, 'alur lama' => false]);

test('Reviu per surat hanya memuat butir dari komite pengguna', function (bool $withRounds) {
    config(['sidewas.reviu_putaran_enabled' => $withRounds]);
    DB::table('tb_komite')->insert(['id' => 2, 'nama_komite' => 'Komite lain']);
    $first = workflowButir('snp');
    $sibling = $first->record->butirSnp()->create(['butir_snp' => 'Butir untuk komite lain']);

    foreach ([1 => $first, 2 => $sibling] as $committee => $butir) {
        SnpReview::create([
            'id_butir_snp' => $butir->id_butir_snp,
            'komite_id' => $committee,
            'tahap_review' => 'tanggapan',
            'status' => 'belum_ditanggapi',
        ]);
    }

    $result = $this->actingAs(workflowUser('pic_snp'))->get(route('snp.reviu.index'))->assertOk();
    $group = $result->viewData('reviews')->first();
    expect($group['butirCount'])->toBe(1)->and($group['items']->pluck('id_butir_snp')->all())->toBe([$first->id_butir_snp]);
    $this->actingAs(workflowUser('viewer_snp'))->get(route('snp.reviu.index'))->assertOk()
        ->assertDontSee('data-snp-legacy-action', false)->assertDontSee('data-reviu-putaran', false);
})->with(['alur putaran' => true, 'alur lama' => false]);

test('progres Kompilasi SNP mengikuti kiriman ke Reviu pada butir atau tahap yang ditampilkan', function (bool $withRounds): void {
    config(['sidewas.alur_revisi_enabled' => $withRounds, 'sidewas.reviu_putaran_enabled' => $withRounds]);
    $this->actingAs(workflowUser('super_admin'));

    $first = workflowButir('snp');
    $second = $first->record->butirSnp()->create(['butir_snp' => 'Butir kedua pada surat yang sama']);
    $second->butirPics()->create(['jenis_pic' => 'utama', 'unit_kerja_id' => 1]);
    $second->butirPics()->create(['jenis_pic' => 'komite', 'komite_id' => 1]);
    $index = route('snp.kompilasi.index');
    $body = ['tahap_kompilasi' => 'tanggapan', 'hasil_kompilasi' => 'Hasil kompilasi resmi'];

    $this->get($index)->assertOk()->assertSee('data-snp-surat-progress="pending"', false)
        ->assertSee('aria-valuenow="0"', false);
    $this->post(route('snp.kompilasi.store', $first), $body)->assertRedirect($index)->assertSessionHasNoErrors();
    $this->get($index)->assertOk()->assertSee('data-snp-workflow-success', false)
        ->assertSee('data-snp-surat-progress="in-progress"', false)->assertSee('aria-valuenow="50"', false);
    $this->get(route('snp.kompilasi.index', ['status' => 'dalam_proses_reviu_dewas', 'unit_kerja_utama_id' => 1]))
        ->assertOk()->assertSee('Filter Lanjutan · 2 aktif')->assertSee('aria-valuenow="100"', false)
        ->assertDontSee($second->id_butir_snp);
    $this->post(route('snp.kompilasi.store', $second), $body)->assertRedirect($index)->assertSessionHasNoErrors();
    $this->get($index)->assertOk()->assertSee('data-snp-surat-progress="complete"', false)
        ->assertSee('aria-valuenow="100"', false)->assertSee('Terkirim ke Reviu');
})->with(['alur putaran' => true, 'alur lama' => false]);

test('daftar surat dan tampilan Kompilasi serta Reviu SNP dapat digunakan pada desktop dan mobile', function (bool $withRounds) {
    config(['sidewas.alur_revisi_enabled' => $withRounds, 'sidewas.reviu_putaran_enabled' => $withRounds]);
    $this->actingAs(workflowUser('super_admin'));

    $first = workflowButir('snp');
    $first->record->update(['perihal_surat' => 'Pembahasan pengawasan pelaksanaan program']);
    $other = workflowButir('snp');
    $sibling = $first->record->butirSnp()->create(['butir_snp' => 'Butir tambahan satu surat']);
    $longReview = SnpButirContent::PREFIX.'<p><strong>Catatan reviu Dewas</strong></p>'
        .str_repeat('<p><em>Pemeriksaan kecukupan dokumen dan keterkaitan bukti pendukung dengan tindak lanjut unit kerja.</em></p>', 12)
        .'<p>Penutup hasil reviu dan rujukan dokumen.</p>';
    foreach ([$first, $sibling, $other] as $butir) {
        SnpReview::query()->insert([
            'id_butir_snp' => $butir->id_butir_snp,
            'komite_id' => 1,
            'tahap_review' => 'tanggapan',
            'status' => 'belum_ditanggapi',
            'hasil_review' => $butir->is($first) ? $longReview : null,
        ]);
    }

    $pages = [];
    $screenshots = getenv('SIDEWAS_SURAT_SCREENSHOT_DIR');
    foreach ($withRounds ? ['tanggapan', 'kompilasi', 'reviu'] : ['kompilasi', 'reviu'] as $page) {
        $pages[] = [
            'mode' => 'surat',
            'page' => $page,
            'suratId' => $first->id_snp,
            'otherId' => $other->id_snp,
            'butirId' => $first->id_butir_snp,
            'legacy' => ! $withRounds,
            'html' => $this->get(route('snp.'.$page.'.index', ['keyword' => 'SURAT-UJI']))->assertOk()->getContent(),
            'screenshot' => $screenshots ? $screenshots.'/'.$page.($withRounds ? '' : '-lama').'.png' : null,
        ];
    }

    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $process = new Process(['node', base_path('tests/Unit/IsianUnitTahap.browser.mjs')], base_path());
    $process->setInput(json_encode([
        'pages' => $pages,
        'css' => $manifest['resources/css/app.css']['file'],
        'workspaceCss' => $manifest['resources/css/workspace-navbar.css']['file'],
        'snpCss' => $manifest['resources/css/snp.css']['file'],
        'js' => $manifest['resources/js/app.js']['file'],
        'logo' => $manifest['resources/js/kunjungan/logo-sidewas.png']['file'],
    ]));
    $process->setTimeout(60)->run();

    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
})->with(['alur putaran' => true, 'alur lama' => false]);
