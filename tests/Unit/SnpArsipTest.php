<?php

use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Services\SuratAwalStatusService;
use Illuminate\Foundation\Vite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

require_once __DIR__.'/WorkflowTestSetup.php';

uses(TestCase::class);

beforeEach(function (): void {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
    (require database_path('migrations/2026_12_03_094640_create_snp_archive_tables.php'))->up();

    DB::connection('mysql_snp')->table('tb_cluster')->insert([
        ['id' => 1, 'nama_cluster' => 'Cluster lama', 'status' => 'inactive'],
        ['id' => 2, 'nama_cluster' => 'Cluster aktif', 'status' => 'active'],
    ]);
    DB::connection('mysql_snp')->table('tb_sub_cluster')->insert([
        'id' => 1, 'cluster_id' => 1, 'nama_sub_cluster' => 'Sub Cluster lama', 'status' => 'inactive',
    ]);
});

function drafArsipSnp(): array
{
    return test()->get(route('snp.arsip.create'))->assertOk()->viewData('formData');
}

function unggahArsipSnp(string $uuid, string $name): string
{
    return test()->post(route('snp.arsip.upload', ['archiveKey' => $uuid, 'jenis' => 'dokumen']), [
        'file' => UploadedFile::fake()->create($name, 8, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertCreated()->json('token');
}

test('nomor surat tidak bisa digunakan ulang di perekaman atau arsip dan edit mengabaikan arsip sendiri', function (): void {
    $admin = workflowUser('admin_snp');
    $this->actingAs($admin);
    DB::connection('mysql_snp')->table('tb_sub_cluster')->insert([
        'id' => 2, 'cluster_id' => 2, 'nama_sub_cluster' => 'Sub Cluster aktif', 'status' => 'active',
    ]);
    $regular = SnpRecord::create(['nomor_surat' => ' B/SNP/REGULER ']);
    $archiveDraft = drafArsipSnp();
    $archiveDraft['surat']['nomor_surat'] = ' B/SNP/ARSIP ';
    $this->postJson(route('snp.arsip.store'), $archiveDraft)->assertCreated();
    $archive = SnpArsip::sole();

    $check = route('snp.perekaman.cek-nomor-surat');
    $index = route('snp.perekaman');
    $newArchiveDraft = drafArsipSnp();
    $messages = [
        'b/snp/reguler' => 'Nomor surat sudah digunakan di Perekaman SNP.',
        'b/snp/arsip' => 'Nomor surat sudah digunakan di Arsip SNP.',
    ];

    foreach ($messages as $number => $message) {
        $this->postJson($check, ['nomor_surat' => ' '.$number.' '])->assertOk()->assertJsonPath('message', $message);
        $this->from($index)->post(route('snp.perekaman.store'), [
            'nomor_surat' => $number, 'tanggal_surat' => '2026-12-02', 'perihal_surat' => 'Surat uji perekaman',
            'cluster_id' => 2, 'sub_cluster_id' => 2,
        ])->assertRedirect($index)->assertSessionHasErrors(['nomor_surat' => $message]);
        $this->get($index)->assertOk()->assertSee($message);

        $newArchiveDraft['surat']['nomor_surat'] = $number;
        $this->postJson(route('snp.arsip.store'), $newArchiveDraft)->assertUnprocessable()
            ->assertJsonValidationErrors('surat.nomor_surat')->assertJsonPath('message', $message);
    }

    $update = route('snp.arsip.update', $archive->uuid);
    $edit = $this->get(route('snp.arsip.edit', $archive->uuid))->viewData('formData');
    $copy = $edit;
    $copy['surat']['nomor_surat'] = trim($regular->nomor_surat);
    $this->patchJson($update, $copy)->assertUnprocessable()
        ->assertJsonValidationErrors('surat.nomor_surat')->assertJsonPath('message', $messages['b/snp/reguler']);
    $this->postJson($check, ['nomor_surat' => ' b/snp/arsip ', 'arsip' => $archive->uuid])
        ->assertOk()->assertJsonPath('message', null);
    $this->patchJson($update, $edit)->assertOk();
    expect(SnpRecord::count())->toBe(1)
        ->and(SnpArsip::count())->toBe(1)
        ->and($archive->refresh()->nomor_surat)->toBe('B/SNP/ARSIP')
        ->and($archive->versi)->toBe(2);

    $this->actingAs(workflowUser('viewer_snp'))->postJson($check, ['nomor_surat' => 'B/SNP/ARSIP'])->assertForbidden();
});

test('admin can save an incomplete archive with manual historic dates then edit its items and rounds without activating SNP', function (): void {
    $admin = workflowUser('admin_snp');
    $this->actingAs($admin);
    $data = drafArsipSnp();
    $data['surat']['perihal_surat'] = 'Pengawasan kepatuhan 2022';
    $data['surat']['tanggal_surat'] = '2022-06-29';
    $data['riwayat_belum_lengkap'] = true;
    $firstButir = Str::uuid()->toString();
    $secondButir = Str::uuid()->toString();
    $data['butir'] = [
        ['key' => $firstButir, 'butir_snp' => 'Rekomendasi 1', 'tanggal_terbit' => '2022-07-08', 'direktorat_id' => 1, 'unit_kerja_utama_id' => 1, 'komite_id' => 1],
        ['key' => $secondButir, 'butir_snp' => 'Rekomendasi 2', 'unit_kerja_pendukung_id' => [1]],
    ];
    $data['putaran'] = [
        ['key' => Str::uuid()->toString(), 'butir_key' => $firstButir, 'nomor_putaran' => 0, 'mulai' => null, 'batas' => null, 'riwayat' => []],
        ['key' => Str::uuid()->toString(), 'butir_key' => $secondButir, 'nomor_putaran' => 0, 'mulai' => null, 'batas' => null, 'riwayat' => []],
    ];
    $this->postJson(route('snp.arsip.store'), $data)->assertCreated()->assertJsonPath('redirect', route('snp.arsip.index'));

    $arsip = SnpArsip::sole();
    expect($arsip->belumLengkap())->toBeTrue()
        ->and($arsip->nomor_surat)->toBeNull()
        ->and($arsip->putaran[0]['mulai'])->toBeNull()
        ->and($arsip->putaran[0]['batas'])->toBeNull()
        ->and(array_column($arsip->butir, 'tanggal_terbit'))->toBe(['2022-06-29', '2022-06-29'])
        ->and(SnpRecord::count())->toBe(0);
    $this->get(route('snp.arsip.index', ['keyword' => 'kepatuhan']))->assertOk()->assertSee('Pengawasan kepatuhan 2022')->assertSee('Riwayat belum lengkap');

    $editUrl = route('snp.arsip.edit', ['arsip' => $arsip->uuid]);
    $edit = $this->get($editUrl)->assertOk()->assertSee('Edit Arsip SNP')->viewData('formData');
    $edit['surat'] = [
        'nomor_surat' => '42/SNP/2022',
        'tanggal_surat' => '2022-06-30',
        'periode_dewas' => '2021-2026',
        'perihal_surat' => 'Pengawasan kepatuhan 2022',
        'cluster_id' => 1,
        'sub_cluster_id' => 1,
    ];
    $edit['riwayat_belum_lengkap'] = false;
    $responseKey = Str::uuid()->toString();
    $edit['putaran'][0] = [
        ...$edit['putaran'][0],
        'mulai' => '2022-07-08',
        'batas' => '2022-07-23',
        'riwayat' => [
            $firstButir => [
                'isian' => [[
                    'key' => $responseKey, 'unit_kerja_id' => 1, 'isi' => '<!--snp-rich:v1--><p><strong>Tanggapan lama</strong></p>',
                    'deliverables' => 'Dokumen awal', 'tanggal' => '2022-07-14', 'tanggal_surat_direksi' => '2022-07-12',
                ]],
                'reviu' => [
                    'hasil_review' => 'Perlu perbaikan', 'deliverables' => 'Bukti penyelesaian', 'status' => 'tindak_lanjut_belum_sesuai',
                    'tanggal_reviu' => '2022-07-22', 'nomor_surat_dewas' => 'DEWAS/42/2022', 'tanggal_surat_dewas' => '2022-07-24',
                ],
            ],
        ],
    ];
    $followUpKey = Str::uuid()->toString();
    $edit['putaran'][] = [
        'key' => $followUpKey,
        'butir_key' => $secondButir,
        'nomor_putaran' => 2,
        'mulai' => null,
        'batas' => '2022-09-05',
        'riwayat' => [
            $secondButir => [
                'isian' => [['key' => Str::uuid()->toString(), 'isi' => 'Tindak lanjut kedua', 'deliverables' => 'Rekaman hasil']],
                'reviu' => ['status' => 'tindak_lanjut_sesuai'],
            ],
        ],
    ];
    $prefix = $edit['putaran'][0]['key'].'-'.$firstButir;
    $edit['berkas'] = [];
    foreach (['dokumen-surat', 'dokumen-memo', $prefix.'-isian-'.$responseKey, $prefix.'-reviu', $prefix.'-memo-reviu'] as $index => $slot) {
        $edit['berkas'][$slot] = unggahArsipSnp($arsip->uuid, 'arsip-'.$index.'.pdf');
    }

    $this->patchJson(route('snp.arsip.update', ['arsip' => $arsip->uuid]), $edit)->assertOk();

    $arsip->refresh();
    $initialHistory = $arsip->putaran[0]['riwayat'][$firstButir];
    expect(SnpArsip::count())->toBe(1)
        ->and($arsip->versi)->toBe(2)
        ->and($arsip->belumLengkap())->toBeFalse()
        ->and($arsip->tanggal_surat->toDateString())->toBe('2022-06-30')
        ->and(array_column($arsip->butir, 'tanggal_terbit'))->toBe(['2022-06-30', '2022-06-30'])
        ->and($arsip->periode_dewas)->toBe('2021-2026')
        ->and($arsip->putaran[0]['mulai'])->toBe('2022-07-08')
        ->and($arsip->putaran[0]['batas'])->toBe('2022-07-23')
        ->and($initialHistory['isian'][0]['isi'])->toContain('<strong>Tanggapan lama</strong>')
        ->and($initialHistory['isian'][0]['tanggal_surat_direksi'])->toBe('2022-07-12')
        ->and($initialHistory['isian'][0]['unit_kerja_id'])->toBeNull()
        ->and($initialHistory['isian'][0])->not->toHaveKey('tanggal')
        ->and($initialHistory)->not->toHaveKey('kompilasi')
        ->and($initialHistory['reviu'])->not->toHaveKey('tanggal_reviu')
        ->and($initialHistory['reviu']['nomor_surat_dewas'])->toBe('DEWAS/42/2022')
        ->and($initialHistory['reviu']['tanggal_surat_dewas'])->toBe('2022-07-24')
        ->and($arsip->putaran[2]['nomor_putaran'])->toBe(2)
        ->and($arsip->putaran[2]['mulai'])->toBeNull()
        ->and($arsip->putaran[2]['riwayat'][$secondButir]['reviu']['status'])->toBe('tindak_lanjut_sesuai')
        ->and(count($arsip->berkas))->toBe(5);

    $history = $arsip->getConnection()->table('tb_arsip_snp_riwayat')->where('arsip_id', $arsip->id)->orderBy('versi')->get();
    expect($history->pluck('versi')->all())->toBe([1, 2])
        ->and($history->last()->user_id)->toBe($admin->id)
        ->and(json_decode($history->first()->data, true)['nomor_surat'])->toBeNull();
    foreach (['tb_record', 'tb_butir_snp', 'tb_butir_pic', 'tb_tanggapan', 'tb_tindak_lanjut', 'tb_kompilasi', 'tb_review', 'tb_surat_tahap'] as $table) {
        expect(DB::connection('mysql_snp')->table($table)->count())->toBe(0);
    }
    expect(app(SuratAwalStatusService::class)->statistics('snp')['total'])->toBe(0);

    foreach ($arsip->berkas as $slot => $document) {
        Storage::disk('local')->assertExists($document['path']);
        $this->get(route('snp.arsip.dokumen', ['arsip' => $arsip->uuid, 'slot' => $slot]))
            ->assertOk()->assertDownload($document['nama']);
    }
    $reopened = $this->get($editUrl)->assertOk()->assertSee('Riwayat perubahan')->viewData('formData');
    expect($reopened['putaran'][2]['riwayat'][$secondButir]['isian'][0]['isi'])->toBe('Tindak lanjut kedua')
        ->and($reopened['berkas']['dokumen-surat']['url'])->toContain('/dokumen/dokumen-surat');

    $this->patchJson(route('snp.arsip.update', ['arsip' => $arsip->uuid]), $edit)
        ->assertUnprocessable()->assertJsonValidationErrors('versi');
});

test('archive authorization, historical images and documents stay within their own archive', function (): void {
    $this->get(route('snp.arsip.index'))->assertRedirect(route('login'));
    $this->actingAs(workflowUser('moderator_snp'));
    $this->get(route('snp.arsip.create'))->assertForbidden();
    $this->postJson(route('snp.arsip.store'), [])->assertForbidden();

    $admin = workflowUser('super_admin');
    $this->actingAs($admin);
    $first = drafArsipSnp();
    $second = drafArsipSnp();
    $token = unggahArsipSnp($first['uuid'], 'surat.pdf');
    $second['berkas']['dokumen-surat'] = $token;
    $this->postJson(route('snp.arsip.store'), $second)->assertUnprocessable()->assertJsonValidationErrors('berkas.dokumen-surat');

    $image = $this->post(route('snp.arsip.upload', ['archiveKey' => $first['uuid'], 'jenis' => 'gambar']), [
        'image' => UploadedFile::fake()->image('gambar.png', 20, 20),
    ], ['Accept' => 'application/json'])->assertCreated()->json('url');
    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs(workflowUser('viewer_snp'))->get($image)->assertNotFound();
    $this->actingAs($admin);

    $second['berkas'] = [];
    $butirKey = Str::uuid()->toString();
    $content = '<!--snp-rich:v1--><p><img src="'.$image.'" data-width="50" alt="Bukti"></p>';
    $second['butir'] = [['key' => $butirKey, 'butir_snp' => $content]];
    $this->postJson(route('snp.arsip.store'), $second)->assertUnprocessable()->assertJsonValidationErrors('butir.0.butir_snp');

    $first['butir'] = $second['butir'];
    $first['berkas']['dokumen-surat'] = $token;
    $this->postJson(route('snp.arsip.store'), $first)->assertCreated();
    expect(SnpArsip::sole()->butir[0]['butir_snp'])->toContain($image);
    $download = route('snp.arsip.dokumen', ['arsip' => $first['uuid'], 'slot' => 'dokumen-surat']);
    $this->actingAs(workflowUser('viewer_snp'));
    $this->get($image)->assertOk();
    $this->get($download)->assertOk()->assertDownload('surat.pdf');
    $this->get(route('snp.arsip.edit', ['arsip' => $first['uuid']]))->assertForbidden();
    $this->post(route('snp.arsip.upload', ['archiveKey' => $first['uuid'], 'jenis' => 'gambar']))->assertForbidden();

    $this->actingAs(workflowUser('viewer_djsn'));
    $this->get($image)->assertForbidden();
    $this->get($download)->assertForbidden();
});

test('only archive managers can confirm deletion of the current archive and its files', function (): void {
    $admin = workflowUser('admin_snp');
    $this->actingAs($admin);
    $draft = drafArsipSnp();
    $draft['surat']['nomor_surat'] = '1/SNP/ARSIP';
    $draft['berkas']['dokumen-surat'] = unggahArsipSnp($draft['uuid'], 'surat.pdf');
    $this->postJson(route('snp.arsip.store'), $draft)->assertCreated();

    $arsip = SnpArsip::sole();
    $other = SnpArsip::factory()->create(['created_by' => $admin->id]);
    $active = SnpRecord::create(['nomor_surat' => $arsip->nomor_surat, 'tanggal_surat' => '2026-11-30']);
    $files = Storage::disk('local');
    $otherFile = 'snp-arsip/'.$other->uuid.'/dokumen/surat.pdf';
    $files->put($otherFile, 'Dokumen arsip lain');
    $imageUrl = $this->post(route('snp.arsip.upload', [$arsip->uuid, 'gambar']), [
        'image' => UploadedFile::fake()->image('gambar.png', 20, 20),
    ], ['Accept' => 'application/json'])->assertCreated()->json('url');
    $this->get($imageUrl)->assertOk();

    $editUrl = route('snp.arsip.edit', $arsip->uuid);
    $deleteUrl = route('snp.arsip.destroy', $arsip->uuid);
    $edit = $this->get($editUrl)->assertOk()->assertSee('Hapus Arsip SNP')->viewData('formData');
    $this->get(route('snp.arsip.create'))->assertOk()->assertDontSee('Hapus Arsip SNP');
    $edit['berkas'] = $draft['berkas'];
    $edit['surat']['perihal_surat'] = 'Arsip dengan revisi terakhir';
    $this->patchJson(route('snp.arsip.update', $arsip->uuid), $edit)->assertOk();
    $confirmation = ['konfirmasi_hapus' => '1', 'versi' => $arsip->refresh()->versi];

    $this->actingAs(workflowUser('viewer_snp'))->deleteJson($deleteUrl, $confirmation)->assertForbidden();
    $this->actingAs($admin)->from($editUrl)->delete($deleteUrl, ['versi' => $arsip->versi])
        ->assertRedirect($editUrl)->assertSessionHasErrors('konfirmasi_hapus');
    $this->get($editUrl)->assertOk()->assertSee('Centang konfirmasi untuk menghapus arsip.');
    $this->deleteJson($deleteUrl, [...$confirmation, 'konfirmasi_hapus' => '0'])
        ->assertUnprocessable()->assertJsonValidationErrors('konfirmasi_hapus');
    $this->deleteJson($deleteUrl, [...$confirmation, 'versi' => $edit['versi']])
        ->assertUnprocessable()->assertJsonValidationErrors('versi');

    $history = $arsip->getConnection()->table('tb_arsip_snp_riwayat')->where('arsip_id', $arsip->id);
    $documentUrl = route('snp.arsip.dokumen', [$arsip->uuid, 'dokumen-surat']);
    expect($history->count())->toBe(2);
    $this->get($documentUrl)->assertDownload('surat.pdf');

    $this->post($deleteUrl, ['_method' => 'DELETE', ...$confirmation])->assertRedirect(route('snp.arsip.index'));
    $this->get(route('snp.arsip.index'))->assertOk()->assertSee('Arsip SNP berhasil dihapus.')->assertDontSee($arsip->nomor_surat);
    $this->get($editUrl)->assertNotFound();
    $this->get($documentUrl)->assertNotFound();
    $this->get($imageUrl)->assertNotFound();
    $this->delete($deleteUrl, $confirmation)->assertNotFound();
    $files->assertMissing('snp-arsip/'.$arsip->uuid)->assertExists($otherFile);
    expect($history->exists())->toBeFalse()
        ->and(SnpArsip::sole()->is($other))->toBeTrue()
        ->and(SnpRecord::sole()->is($active))->toBeTrue();
});

test('invalid round membership and mismatched cluster are rejected before recording an archive', function (): void {
    $this->actingAs(workflowUser('admin_snp'));
    $data = drafArsipSnp();
    $data['surat']['cluster_id'] = 2;
    $data['surat']['sub_cluster_id'] = 1;
    $butirKey = Str::uuid()->toString();
    $data['butir'] = [['key' => $butirKey]];
    $data['putaran'][] = ['key' => Str::uuid()->toString(), 'butir_key' => $butirKey, 'nomor_putaran' => 0,
        'riwayat' => [Str::uuid()->toString() => ['isian' => []]]];
    $data['putaran'][] = ['key' => Str::uuid()->toString(), 'butir_key' => $butirKey, 'nomor_putaran' => 0, 'riwayat' => []];
    $this->postJson(route('snp.arsip.store'), $data)->assertUnprocessable()
        ->assertJsonValidationErrors(['surat.sub_cluster_id', 'putaran.0.riwayat', 'putaran']);
    expect(SnpArsip::count())->toBe(0);
});

test('new archive stages accept one response per stage and validate the optional director letter date', function (): void {
    $this->actingAs(workflowUser('admin_snp'));
    $data = drafArsipSnp();
    $butirKey = Str::uuid()->toString();
    $data['butir'] = [['key' => $butirKey]];
    $responses = [
        ['key' => Str::uuid()->toString(), 'isi' => 'Tanggapan pertama'],
        ['key' => Str::uuid()->toString(), 'isi' => 'Tanggapan kedua'],
    ];
    $data['putaran'][] = [
        'key' => Str::uuid()->toString(), 'butir_key' => $butirKey, 'nomor_putaran' => 0,
        'riwayat' => [$butirKey => ['isian' => $responses]],
    ];
    $field = 'putaran.0.riwayat.'.$butirKey.'.isian';
    $this->postJson(route('snp.arsip.store'), $data)->assertUnprocessable()->assertJsonValidationErrors($field);
    $data['putaran'][0]['riwayat'][$butirKey]['isian'] = [$responses[0] + ['tanggal_surat_direksi' => '2022-02-31']];
    $this->postJson(route('snp.arsip.store'), $data)->assertUnprocessable()->assertJsonValidationErrors($field.'.0.tanggal_surat_direksi');
    expect(SnpArsip::count())->toBe(0);
});

test('each archived butir is edited on its own page and saved before adding the next', function (): void {
    $this->withVite();
    app(Vite::class)->useHotFile(base_path('tests/Unit/snp-arsip-vite-hot'));
    $this->app['url']->forceRootUrl('http://127.0.0.1');
    $this->actingAs(workflowUser('admin_snp'));
    $draft = drafArsipSnp();
    $draft['surat']['perihal_surat'] = 'Arsip dari formulir browser';
    $draft['surat']['tanggal_surat'] = '2022-06-29';
    $draft['lanjut'] = 'butir_baru';
    $createButir = route('snp.arsip.butir.create', $draft['uuid']);
    $this->postJson(route('snp.arsip.store'), $draft)->assertCreated()->assertJsonPath('redirect', $createButir);
    $arsip = SnpArsip::sole();
    expect($arsip->butir)->toBe([])->and($arsip->belumLengkap())->toBeTrue();

    $page = $this->get($createButir)->assertOk()->assertSee('Tambah Butir 1');
    $editUrl = route('snp.arsip.edit', $arsip->uuid);
    $editPage = $this->get($editUrl)->assertOk();
    $perekamanUrl = route('snp.perekaman');
    $perekaman = $this->get($perekamanUrl)->assertOk();
    $browser = new Process(['node', base_path('tests/Unit/SnpArsip.browser.mjs')], base_path());
    $browser->setInput(json_encode([
        'url' => $createButir,
        'html' => $page->getContent(),
        'editUrl' => $editUrl,
        'editHtml' => $editPage->getContent(),
        'perekamanUrl' => $perekamanUrl,
        'perekamanHtml' => $perekaman->getContent(),
    ], JSON_THROW_ON_ERROR));
    $browser->setTimeout(90);
    $browser->run();
    expect($browser->isSuccessful())->toBeTrue($browser->getOutput().$browser->getErrorOutput());

    $submitted = json_decode($browser->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $update = route('snp.arsip.update', $arsip->uuid);
    $this->patchJson($update, $submitted)->assertOk()->assertJsonPath('redirect', $createButir);
    $first = $arsip->refresh()->butir[0]['key'];
    expect(collect($arsip->putaran)->pluck('nomor_putaran')->all())->toBe([0, 1, 2])
        ->and($arsip->putaran[0]['riwayat'][$first]['isian'][0]['nomor_surat_direksi'])->toBe('DIR/TANGGAPAN/22')
        ->and($arsip->putaran[0]['riwayat'][$first]['isian'][0]['tanggal_surat_direksi'])->toBe('2022-07-12')
        ->and($arsip->putaran[0]['riwayat'][$first]['reviu']['hasil_review'])->toContain('Catatan reviu arsip')
        ->and($arsip->putaran[0]['riwayat'][$first]['reviu']['nomor_surat_dewas'])->toBe('DEWAS/REVIU/22')
        ->and($arsip->putaran[0]['riwayat'][$first]['reviu']['tanggal_surat_dewas'])->toBe('2022-07-24')
        ->and($arsip->putaran[1])->not->toHaveKey('nomor_surat_direksi')
        ->and($arsip->putaran[1]['riwayat'][$first]['isian'][0]['nomor_surat_direksi'])->toBe('DIR/PUTARAN/22')
        ->and($arsip->putaran[2]['riwayat'][$first]['isian'])->toBe([])
        ->and($arsip->putaran[2]['nomor_surat_direksi'] ?? null)->toBeNull();

    $next = $this->get($createButir)->assertOk()->assertSee('Tambah Butir 2')->viewData('formData');
    $second = $next['butir'][1]['key'];
    $next['butir'][1]['butir_snp'] = 'Butir kedua';
    $next['putaran'][] = [
        'key' => Str::uuid()->toString(),
        'butir_key' => $second,
        'riwayat' => [$second => ['isian' => [['key' => Str::uuid()->toString(), 'isi' => 'Isian tanpa nomor surat']]]],
    ];
    $next['lanjut'] = 'daftar_butir';
    $this->patchJson($update, $next)->assertOk()->assertJsonPath('redirect', route('snp.arsip.edit', $arsip->uuid).'#arsip-butir-heading');
    $arsip->refresh();
    expect(count($arsip->butir))->toBe(2)
        ->and(count($arsip->putaran))->toBe(4)
        ->and($arsip->jumlahPutaranTindakLanjut())->toBe(3)
        ->and($arsip->statusSuratArsip())->toBe('proses')
        ->and($arsip->nomor_surat)->toBeNull()
        ->and($arsip->butir[0]['butir_snp'])->toContain('Butir pertama')
        ->and($arsip->butir[1]['butir_snp'])->toContain('Butir kedua')
        ->and($arsip->putaran[3]['nomor_putaran'])->toBe(1);

    $this->get(route('snp.arsip.edit', $arsip->uuid))->assertOk()->assertDontSee('id="arsip-data-butir"', false);
    $this->get(route('snp.arsip.butir.edit', [$arsip->uuid, $first]))->assertOk()->assertSee('Edit Butir 1');
    $this->get(route('snp.arsip.butir.edit', [$arsip->uuid, Str::uuid()->toString()]))->assertNotFound();
    $this->actingAs(workflowUser('viewer_snp'))->get($createButir)->assertForbidden();
});

test('legacy archive rounds reopen under their own butir and keep manual dates and documents after edit', function (): void {
    (require database_path('migrations/2026_12_03_114520_add_independent_snp_butir_workflow.php'))->up();
    $this->actingAs(workflowUser('admin_snp'));
    $a = Str::uuid()->toString();
    $b = Str::uuid()->toString();
    $initial = Str::uuid()->toString();
    $followUp = Str::uuid()->toString();
    $unlinked = Str::uuid()->toString();
    $uuid = Str::uuid()->toString();
    $legacyIsian = [
        ['key' => Str::uuid()->toString(), 'unit_kerja_id' => 1, 'isi' => 'Isian awal tersimpan', 'tanggal' => '2020-02-08'],
        ['key' => Str::uuid()->toString(), 'unit_kerja_id' => 99, 'isi' => 'Isian tambahan tersimpan', 'tanggal' => '2020-02-09'],
    ];
    $legacyKompilasi = ['hasil_kompilasi' => 'Arsip B', 'tanggal' => '2020-02-10'];
    $compilationSlot = $followUp.'-'.$b.'-kompilasi';
    $extraResponseSlot = $followUp.'-'.$b.'-isian-'.$legacyIsian[1]['key'];
    $compilationPath = 'snp-arsip/'.$uuid.'/dokumen/kompilasi.pdf';
    $extraResponsePath = 'snp-arsip/'.$uuid.'/dokumen/tanggapan-lama.pdf';
    Storage::disk('local')->put($compilationPath, '%PDF-1.4');
    Storage::disk('local')->put($extraResponsePath, '%PDF-1.4');
    $arsip = SnpArsip::factory()->create([
        'uuid' => $uuid,
        'nomor_surat' => '2/ARSIP/UJI',
        'butir' => [['key' => $a, 'butir_snp' => 'Butir A'], ['key' => $b, 'butir_snp' => 'Butir B']],
        'putaran' => [
            ['key' => $initial, 'nomor_putaran' => 0, 'mulai' => '2020-01-01', 'batas' => null, 'riwayat' => [
                $a => ['reviu' => ['status' => 'tindak_lanjut_sesuai']],
            ]],
            [
                'key' => $followUp, 'nomor_putaran' => 1, 'nomor_surat_direksi' => 'DIR/PUTARAN/LAMA',
                'mulai' => '2020-02-01', 'batas' => '2020-02-19',
                'riwayat' => [
                    $a => ['isian' => []],
                    $b => ['isian' => $legacyIsian, 'kompilasi' => $legacyKompilasi, 'reviu' => ['tanggal_reviu' => '2020-02-12']],
                ],
            ],
            ['key' => $unlinked, 'nomor_putaran' => 2, 'mulai' => '2020-03-08', 'batas' => null, 'riwayat' => []],
        ],
        'berkas' => [
            $compilationSlot => ['path' => $compilationPath, 'nama' => 'kompilasi.pdf'],
            $extraResponseSlot => ['path' => $extraResponsePath, 'nama' => 'tanggapan-lama.pdf'],
        ],
    ]);
    $draf = $this->get(route('snp.arsip.edit', $arsip->uuid))->assertOk()->viewData('formData');
    expect(collect($draf['putaran'])->where('butir_key', $a)->pluck('nomor_putaran')->all())->toBe([0])
        ->and(collect($draf['putaran'])->where('butir_key', $b)->pluck('nomor_putaran')->values()->all())->toBe([0, 1])
        ->and(collect($draf['putaran'])->firstWhere('key', $unlinked)['butir_key'])->toBeNull()
        ->and($arsip->statusSuratArsip())->toBe('proses');

    $draf['berkas'] = [];
    $round = array_search($followUp, array_column($draf['putaran'], 'key'), true);
    $draf['putaran'][$round]['riwayat'][$b]['isian'] = [
        ['key' => $legacyIsian[0]['key'], 'isi' => 'Tanggapan arsip diperbarui', 'tanggal_surat_direksi' => '2020-02-07'],
    ];
    unset($draf['putaran'][$round]['riwayat'][$b]['kompilasi']);
    $draf['putaran'][$round]['riwayat'][$b]['reviu'] = [
        'status' => 'tidak_dapat_ditindaklanjuti', 'nomor_surat_dewas' => 'DEWAS/2020', 'tanggal_surat_dewas' => '2020-02-16',
    ];
    $this->patchJson(route('snp.arsip.update', $arsip->uuid), $draf)->assertOk();
    $arsip->refresh();
    expect($arsip->status)->toBe('selesai')->and($arsip->keputusanButir($a))->toBe('tindak_lanjut_sesuai')
        ->and($arsip->keputusanButir($b))->toBe('tidak_dapat_ditindaklanjuti')
        ->and(collect($arsip->putaran)->firstWhere('key', $unlinked)['mulai'])->toBe('2020-03-08');
    $storedRound = collect($arsip->putaran)->firstWhere('key', $followUp);
    $stored = $storedRound['riwayat'][$b];
    expect($storedRound['nomor_surat_direksi'])->toBe('DIR/PUTARAN/LAMA')
        ->and($storedRound['mulai'])->toBe('2020-02-01')
        ->and($stored['reviu']['tanggal_reviu'])->toBe('2020-02-12')
        ->and($stored['reviu']['tanggal_surat_dewas'])->toBe('2020-02-16')
        ->and($stored['isian'][0]['tanggal_surat_direksi'])->toBe('2020-02-07')
        ->and($stored['isian'][0]['tanggal'])->toBe('2020-02-08')
        ->and($stored['isian'][0]['unit_kerja_id'])->toBe(1)
        ->and($stored['isian'][1])->toBe($legacyIsian[1])
        ->and($stored['kompilasi'])->toBe($legacyKompilasi);
    $this->get(route('snp.arsip.dokumen', [$arsip->uuid, $compilationSlot]))->assertOk()->assertDownload('kompilasi.pdf');
    $this->get(route('snp.arsip.dokumen', [$arsip->uuid, $extraResponseSlot]))->assertOk()->assertDownload('tanggapan-lama.pdf');
    $this->get(route('snp.perekaman', ['status' => 'selesai']))->assertOk()->assertSee($arsip->nomor_surat)
        ->assertSee('Arsip lama')->assertSee('Tindak Lanjut 1');
    foreach (['snp.tanggapan.index', 'snp.kompilasi.index', 'snp.reviu.index', 'snp.tindak-lanjut.index'] as $route) {
        $this->actingAs(workflowUser('super_admin'))->get(route($route))->assertOk()->assertDontSee($arsip->nomor_surat);
    }
});

test('Perekaman lists and paginates regular letters with tagged archives while keeping active statistics', function (): void {
    $this->travelTo(Carbon::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));
    $admin = workflowUser('admin_snp');
    $this->actingAs($admin);

    $letter = SnpRecord::create(['nomor_surat' => 'Surat biasa 2026', 'tanggal_surat' => '2026-11-30']);
    $letter->forceFill(['created_at' => '2026-12-01 08:00:00'])->saveQuietly();
    $olderLetter = SnpRecord::create(['nomor_surat' => 'Surat biasa berikutnya', 'tanggal_surat' => '2026-11-25']);
    $olderLetter->forceFill(['created_at' => '2026-11-27 08:00:00'])->saveQuietly();

    $archive = SnpArsip::factory()->create([
        'nomor_surat' => 'ARK/42/2022',
        'perihal_surat' => 'Arsip pengawasan',
        'tanggal_surat' => '2022-06-29',
        'created_at' => '2026-12-02 08:00:00',
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
        'cluster_id' => 1,
        'sub_cluster_id' => 1,
        'butir' => [[
            'key' => Str::uuid()->toString(), 'butir_snp' => 'Rekomendasi pengawasan lama', 'direktorat_id' => 1,
            'unit_kerja_utama_id' => '1', 'unit_kerja_pendukung_id' => [1], 'komite_id' => 1,
        ]],
        'putaran' => [['key' => Str::uuid()->toString(), 'nomor_putaran' => 0, 'mulai' => '2022-07-08', 'batas' => '2022-07-23', 'riwayat' => []]],
    ]);
    SnpArsip::factory()->create([
        'nomor_surat' => 'Arsip lama berikutnya', 'created_at' => '2026-11-26 08:00:00',
        'created_by' => $admin->id, 'updated_by' => $admin->id,
    ]);

    $perekaman = route('snp.perekaman');
    $edit = route('snp.arsip.edit', ['arsip' => $archive->uuid]);
    $pageOne = $this->get($perekaman)->assertOk()
        ->assertSeeInOrder(['ARK/42/2022-SNP', 'Arsip lama', 'Surat biasa 2026-SNP'])
        ->assertSee('data-snp-jenis="arsip"', false)
        ->assertSee('data-snp-jenis="aktif"', false)
        ->assertSee('Rekomendasi pengawasan lama')
        ->assertSee('08/07/2022')
        ->assertSee('23/07/2022')
        ->assertSee('Riwayat tanggal')
        ->assertSee($edit)
        ->assertSee('Total mencakup 2 surat arsip.')
        ->assertSeeInOrder(['Surat biasa berikutnya-SNP', 'Arsip lama berikutnya-SNP']);
    expect($pageOne->viewData('records')->total())->toBe(4)
        ->and($pageOne->viewData('records')->perPage())->toBe(10)
        ->and($pageOne->viewData('records')->count())->toBe(4)
        ->and($pageOne->viewData('statistik')['total'])->toBe(4)
        ->and(app(SuratAwalStatusService::class)->statistics('snp')['total'])->toBe(2)
        ->and($pageOne->viewData('archiveDetails')[$archive->id]['butirs'][0]['pic_pendukung'])->toBe(['Unit Uji']);

    foreach ([
        ['keyword' => 'ARK/42/2022-SNP'],
        ['keyword' => 'Rekomendasi pengawasan'],
        ['tanggal_mulai' => '2022-06-28', 'tanggal_selesai' => '2022-06-30', 'cluster_id' => 1, 'sub_cluster_id' => 1],
        ['direktorat_id' => 1, 'unit_kerja_utama_id' => 1, 'unit_kerja_pendukung_id' => 1, 'komite_id' => 1],
    ] as $filters) {
        $this->get(route('snp.perekaman', $filters))->assertOk()->assertSee('ARK/42/2022-SNP')
            ->assertDontSee('Surat biasa 2026-SNP')->assertDontSee('Arsip lama berikutnya-SNP');
    }
    $this->get(route('snp.perekaman', ['status' => 'draft']))->assertOk()
        ->assertDontSee('data-snp-jenis="arsip"', false)->assertSee('Surat biasa 2026-SNP');
    $this->get(route('snp.perekaman', ['keterlambatan' => 'terlambat']))->assertOk()
        ->assertDontSee('data-snp-jenis="arsip"', false);

    $this->actingAs(workflowUser('viewer_snp'))->get($perekaman)->assertOk()
        ->assertSee('ARK/42/2022-SNP')->assertSee('Arsip lama')->assertDontSee($edit);
});
