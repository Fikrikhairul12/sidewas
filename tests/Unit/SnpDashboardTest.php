<?php

use App\Models\SnpRecord;
use App\Models\SuratTahap;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

test('SNP dashboard counts each letter once and filters its summaries by the recorded Dewas period', function () {
    setUpWorkflowTestDatabase();
    $this->withoutVite();
    $user = workflowUser('super_admin');
    $db = DB::connection('mysql_snp');
    DB::table('tb_komite')->where('id', 1)->update(['kode_komite' => 'KAAI']);
    $secondCommittee = DB::table('tb_komite')->insertGetId(['nama_komite' => 'Komite kedua', 'kode_komite' => 'KPMR']);
    $secondUnit = DB::table('tb_unit_kerja')->insertGetId(['direktorat_id' => 1, 'nama_unit' => 'Unit Pendukung Uji', 'kode_unit' => 'UPU']);
    $areaId = $db->table('tb_cluster')->insertGetId(['nama_cluster' => 'Akuntansi dan Keuangan']);

    $letter = function (string $number, string $date, ?string $period, string $status) use ($db): SnpRecord {
        $id = $db->table('tb_record')->insertGetId([
            'id_snp' => $number, 'nomor_surat' => $number, 'tanggal_surat' => $date, 'periode_dewas' => $period, 'status' => $status,
        ]);

        return SnpRecord::findOrFail($id);
    };
    $butir = function (SnpRecord $letter, int $number, ?int $committee = 1) use ($db): string {
        $key = $letter->id_snp.'.'.$number;
        $db->table('tb_butir_snp')->insert(['id_snp' => $letter->id_snp, 'id_butir_snp' => $key, 'butir_snp' => 'Butir uji']);
        if ($committee !== null) {
            $db->table('tb_butir_pic')->insert(['id_butir_snp' => $key, 'jenis_pic' => 'komite', 'komite_id' => $committee]);
        }

        return $key;
    };

    $closed = $letter('SNP-SELESAI', '2026-01-10', '2021-2026', 'tindak_lanjut_sesuai');
    $closedButir = $butir($closed, 1);
    $butir($closed, 2);
    $butir($closed, 3, $secondCommittee);
    foreach (['Tanggapan unit pertama', 'Tanggapan unit kedua'] as $content) {
        $db->table('tb_tanggapan')->insert(['id_butir_snp' => $closedButir, 'tanggapan' => $content]);
    }

    $revised = $letter('SNP-REVISI', '2026-11-25', '2026-2031', 'proses_tindak_lanjut_belum_sesuai');
    $revisedButir = $butir($revised, 1);
    $initial = SuratTahap::factory()->forSurat($revised)->create();
    $current = SuratTahap::factory()->forSurat($revised)->tindakLanjut(1)->create();
    $db->table('tb_record')->where('id', $revised->id)->update(['tahap_aktif_id' => $current->id]);
    $db->table('tb_tanggapan')->insert(['id_butir_snp' => $revisedButir, 'tahap_id' => $initial->id, 'tanggapan' => '   ']);
    $db->table('tb_tindak_lanjut')->insert(['id_butir_snp' => $revisedButir, 'tahap_id' => $current->id, 'tindak_lanjut' => 'Isian putaran perbaikan']);
    $db->table('tb_kompilasi')->insert(['id_butir_snp' => $revisedButir, 'tahap_id' => $initial->id, 'status' => 'dalam_proses_reviu_dewas']);

    $review = $letter('SNP-REVIU', '2025-12-22', null, 'proses');
    $reviewButir = $butir($review, 1, $secondCommittee);
    $initial = SuratTahap::factory()->forSurat($review)->create();
    $db->table('tb_record')->where('id', $review->id)->update(['tahap_aktif_id' => $initial->id]);
    $db->table('tb_tanggapan')->insert(['id_butir_snp' => $reviewButir, 'tahap_id' => $initial->id, 'tanggapan' => 'Sudah ditanggapi']);
    $db->table('tb_kompilasi')->insert(['id_butir_snp' => $reviewButir, 'tahap_id' => $initial->id, 'status' => 'dalam_proses_reviu_dewas']);

    $butir($letter('SNP-TIDAK-DAPAT', '2026-11-04', '2026-2031', 'tidak_dapat_ditindaklanjuti'), 1, null);
    $butir($letter('SNP-BELUM', '2026-11-06', '2026-2031', 'terbit'), 1, null);
    $butir($letter('SNP-DRAFT', '2026-11-08', '2026-2031', 'draft'), 1);
    $db->table('tb_record')->whereIn('id', [$closed->id, $revised->id, $review->id])->update(['cluster_id' => $areaId]);
    foreach ([[$revisedButir, 1, 'utama'], [$revisedButir, $secondUnit, 'pendukung'], [$closedButir, 1, 'utama']] as [$id, $unit, $type]) {
        $db->table('tb_butir_pic')->insert(['id_butir_snp' => $id, 'unit_kerja_id' => $unit, 'jenis_pic' => $type]);
    }

    $this->actingAs($user);
    $response = $this->get(route('snp.dashboard'))->assertOk()
        ->assertSee('Tanggapan awal Direksi')
        ->assertSee('Lihat 3 surat tanpa tanggapan awal')
        ->assertSee('Rekap Status Tindak Lanjut SNP per Komite')
        ->assertSee('Rekap Status Tindak Lanjut SNP per Tahun')
        ->assertSee('Rekap SNP per Area Pengawasan')
        ->assertSee('Butir SNP dalam Proses per Direktorat dan Unit PIC')
        ->assertDontSee('SNP-DRAFT');

    expect($response->viewData('counts'))
        ->toBe(['surat' => 5, 'selesai' => 3, 'reviu' => 1, 'kompilasi' => 1, 'direksi' => 1, 'tidak_dapat' => 1])
        ->and($response->viewData('responded'))->toBe(2)
        ->and($response->viewData('pending')->pluck('id_snp')->all())->toBe(['SNP-REVISI', 'SNP-BELUM', 'SNP-TIDAK-DAPAT'])
        ->and(array_column($response->viewData('years'), 'label'))->toBe(['2025', '2026']);

    $committees = collect($response->viewData('committees'))->keyBy('label');
    expect($committees['KAAI']['counts']['surat'])->toBe(2)
        ->and($committees['KPMR']['counts']['surat'])->toBe(2)
        ->and($committees['KAAI']['counts']['selesai'])->toBe(2);

    $area = collect($response->viewData('areas'))->firstWhere('id', $areaId);
    expect($area['counts']['surat'])->toBe(3)
        ->and($area['by_committee'])->toMatchArray([1 => 2, $secondCommittee => 2])
        ->and($area['by_period'])->toMatchArray(['2021-2026' => 1, '2026-2031' => 1, 'belum' => 1])
        ->and($response->viewData('picGroups')['direktorat'][0]['total'])->toBe(1)
        ->and($response->viewData('picGroups')['unit'])->toHaveCount(2);

    $filtered = $this->get(route('snp.dashboard', ['periode_dewas' => '2026-2031']))->assertOk()
        ->assertSee('Lihat 3 surat tanpa tanggapan awal')
        ->assertSee('for="snp-period"', false)
        ->assertSee('id="snp-period" name="periode_dewas"', false)
        ->assertSee('value="2026-2031" selected', false);
    expect($filtered->viewData('counts'))->toBe(['surat' => 3, 'selesai' => 0, 'reviu' => 0, 'kompilasi' => 1, 'direksi' => 1, 'tidak_dapat' => 1])
        ->and(array_column($filtered->viewData('years'), 'label'))->toBe(['2026']);

    $this->get(route('snp.dashboard', ['periode_dewas' => '2016-2021']))->assertOk()
        ->assertSee('Belum ada surat terbit pada periode ini.');

    $detail = $this->get(route('snp.dashboard.detail', ['tampilan' => 'status', 'area_id' => $areaId, 'urut' => 'tahun', 'arah' => 'naik']))->assertOk()
        ->assertSee('Akuntansi dan Keuangan')->assertSee('Status Surat &amp; Butir', false)
        ->assertDontSee('snp-dashboard-page', false);
    expect($detail->viewData('rows')->total())->toBe(3)
        ->and($detail->viewData('rows')->first()['entry']['record']->id)->toBe($review->id);

    $detail = $this->get(route('snp.dashboard.detail', [
        'tampilan' => 'proses', 'periode_dewas' => '2026-2031', 'direktorat_id' => 1, 'keyword' => 'UPU',
    ]))->assertOk()
        ->assertSee('Unit Pendukung Uji')
        ->assertSee('Kompilasi')
        ->assertSee('for="snp-detail-period"', false)
        ->assertSee('id="snp-detail-period" name="periode_dewas"', false)
        ->assertSee('value="2026-2031" selected', false)
        ->assertSee('name="tampilan" value="proses"', false)
        ->assertSee('name="direktorat_id" value="1"', false);
    expect($detail->viewData('rows')->total())->toBe(1)
        ->and($detail->viewData('rows')->first()['item']['butir']->id_butir_snp)->toBe($revisedButir);
});

test('workspace has one SNP entry and the module navbar honors existing permissions and workflow settings', function () {
    setUpWorkflowTestDatabase(false);
    $this->withoutVite();
    config(['sidewas.reviu_putaran_enabled' => true, 'sidewas.alur_revisi_enabled' => false]);

    $this->get(route('snp.dashboard'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('snp.dashboard'))->assertForbidden();
    $this->get(route('snp.dashboard.detail'))->assertForbidden();

    $this->actingAs(workflowUser('pic_snp'));
    $response = $this->get(route('snp.dashboard'))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $workspaceLinks = $xpath->query('//dialog[@id="workspace-dialog"]//a[contains(@href, "/snp/")]');
    $navbarLinks = $xpath->query('//nav[@aria-label="Navigasi SNP Dewas"]//a');

    expect($workspaceLinks->length)->toBe(1)
        ->and($workspaceLinks->item(0)->getAttribute('href'))->toBe(route('snp.dashboard'))
        ->and($navbarLinks->item(0)->getAttribute('aria-current'))->toBe('page')
        ->and(array_map(fn (DOMElement $link): string => trim($link->textContent), iterator_to_array($navbarLinks)))
        ->toBe(['Dashboard', 'Detil TL SNP', 'Perekaman', 'Tanggapan', 'Reviu', 'Cetak Laporan']);
    $this->get(route('snp.kompilasi.index'))->assertForbidden();

    $statistics = $this->get(route('dashboard', ['jenis_rapat' => 'snp']))->assertOk();
    $document->loadHTML($statistics->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('count(//nav[@aria-label="Navigasi SNP Dewas"])'))->toBe(0.0)
        ->and($xpath->evaluate('count(//dialog[@id="workspace-dialog"]//a[@aria-label="Statistik" and @aria-current="location"])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//dialog[@id="workspace-dialog"]//*[self::a or self::summary][@aria-label="Ragab" or @aria-label="Manajemen Unit Kerja"])'))->toBe(0.0);

    config(['sidewas.reviu_putaran_enabled' => false]);
    $this->get(route('snp.perekaman'))->assertOk()
        ->assertSee('aria-label="Navigasi SNP Dewas"', false)
        ->assertSee('href="'.route('snp.tindak-lanjut.index').'"', false);
});

test('SNP dashboard renders the scoped theme, charts, and navigation across screen sizes', function () {
    setUpWorkflowTestDatabase();
    config(['sidewas.reviu_putaran_enabled' => true, 'sidewas.alur_revisi_enabled' => true]);
    Vite::useHotFile(storage_path('framework/testing/snp-navbar-vite.hot'));
    $db = DB::connection('mysql_snp');
    DB::table('tb_komite')->where('id', 1)->update(['kode_komite' => 'KPKB']);
    $groups = [
        ['KPKB', 'Pelaporan', 2023, ['tindak_lanjut_sesuai', 'tindak_lanjut_sesuai', 'terbit', 'terbit']],
        ['KPMR', 'Operasional', 2025, ['tindak_lanjut_sesuai', 'proses', 'terbit', 'tindak_lanjut_sesuai', 'proses', 'terbit', 'terbit']],
        ['KAAI', 'Teknologi', 2026, ['proses', 'terbit', 'tidak_dapat_ditindaklanjuti', 'tindak_lanjut_sesuai', 'proses']],
    ];
    foreach ($groups as [$committee, $name, $year, $statuses]) {
        $committeeId = $committee === 'KPKB' ? 1 : DB::table('tb_komite')->insertGetId(['nama_komite' => 'Komite '.$name, 'kode_komite' => $committee]);
        $areaId = $db->table('tb_cluster')->insertGetId(['nama_cluster' => 'Area Pengawasan '.$name]);
        $directorateId = DB::table('tb_direktorat')->insertGetId(['nama_direktorat' => 'Direktorat '.$name]);
        $unitId = DB::table('tb_unit_kerja')->insertGetId(['direktorat_id' => $directorateId, 'nama_unit' => 'Unit '.$name]);

        foreach ($statuses as $index => $status) {
            $butir = workflowButir('snp');
            $butir->record->updateQuietly([
                'cluster_id' => $areaId,
                'status' => $status,
                'tanggal_surat' => $year.'-10-21',
                'periode_dewas' => $year < 2026 ? '2021-2026' : '2026-2031',
            ]);
            $pics = $db->table('tb_butir_pic')->where('id_butir_snp', $butir->id_butir_snp);
            (clone $pics)->where('jenis_pic', 'komite')->update(['komite_id' => $committeeId]);
            $pics->where('jenis_pic', 'utama')->update(['unit_kerja_id' => $unitId]);
            if ($status !== 'terbit') {
                $db->table('tb_tanggapan')->insert(['id_butir_snp' => $butir->id_butir_snp, 'tanggapan' => 'Tanggapan uji']);
            }
            if ($status === 'proses' && $index % 2 === 0) {
                $db->table('tb_kompilasi')->insert(['id_butir_snp' => $butir->id_butir_snp, 'status' => 'dalam_proses_reviu_dewas']);
            }
        }
    }
    $user = workflowUser('super_admin')->forceFill([
        'name' => 'Nama Pengguna yang Panjang di SIDEWAS',
        'email' => 'nama.pengguna@sidewas.test',
    ]);
    $dashboard = $this->actingAs($user)->get(route('snp.dashboard'))->assertOk()
        ->assertSee('snp-dashboard-page', false)
        ->assertSee('data-navigation-indicator', false)
        ->assertSee('id="snp-committee-chart"', false)
        ->assertSee('id="snp-year-chart"', false);

    $statistics = $this->get(route('dashboard', ['jenis_rapat' => 'snp']))->assertOk()
        ->assertDontSee('snp-dashboard-page', false);

    $process = new Process(['node', base_path('tests/Unit/SnpNavbar.browser.mjs')], base_path());
    $process->setInput(json_encode([
        '/snp/dashboard' => $dashboard->getContent(),
        '/' => $statistics->getContent(),
    ], JSON_THROW_ON_ERROR));
    $process->setTimeout(60)->run();
    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});
