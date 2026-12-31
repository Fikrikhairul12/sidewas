<?php

use App\Enums\TahapProses;
use App\Models\LogActivity;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpReview;
use App\Models\SuratTahap;
use App\Models\User;
use App\Services\KompilasiTahapService;
use App\Services\ReviuBahanPreviewService;
use App\Services\SnpButirContent;
use App\Services\SnpDashboard;
use App\Services\SnpReviewCorrection;
use App\Services\SuratTanggalService;
use App\Services\WorkflowReadinessService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function (): void {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
    Storage::fake('public');
});

function migrateSnpButirWorkflow(): void
{
    (require database_path('migrations/2026_12_03_114520_add_independent_snp_butir_workflow.php'))->up();
}

function snpWorkflowLetter(): array
{
    $actor = workflowUser('super_admin');
    $record = SnpRecord::create(['nomor_surat' => 'SNP-UJI-BUTIR', 'tanggal_surat' => '2025-12-01']);
    $butirs = collect(['A', 'B', 'C'])->mapWithKeys(function (string $name) use ($record): array {
        $butir = $record->butirSnp()->create(['butir_snp' => 'Butir '.$name]);
        $butir->butirPics()->create(['jenis_pic' => 'komite', 'komite_id' => 1]);
        $butir->butirPics()->create(['jenis_pic' => 'utama', 'unit_kerja_id' => 1]);

        return [$name => $butir->fresh()];
    });

    return [$actor, $record, $butirs['A'], $butirs['B'], $butirs['C']];
}

function snpWorkflowInput(User $actor, SnpButir $butir, SuratTahap $stage): void
{
    $isFollowUp = $stage->tahap_proses === TahapProses::TindakLanjut;
    test()->actingAs($actor)->post($isFollowUp ? route('snp.tindak-lanjut.store') : route('snp.tanggapan.store', $butir), [
        'butir_id' => $butir->id, 'tahap_id' => $stage->id,
        'butir_pic_id' => $butir->butirPics()->firstWhere('jenis_pic', 'utama')->id,
        'isi' => 'Jawaban '.$butir->butir_snp, 'deliverables' => 'Bukti',
        'nomor_surat_direksi' => 'DIR/ISIAN/'.$stage->id, 'tanggal_surat_direksi' => '2025-12-02',
        ...($isFollowUp ? [] : ['batas_waktu' => '2025-12-16']),
    ])->assertRedirect()->assertSessionHasNoErrors();
}

function snpWorkflowCompile(User $actor, SnpButir $butir, SuratTahap $stage, array $extra = []): SnpReview
{
    test()->actingAs($actor)->post(route('snp.kompilasi.store', $butir), $extra + [
        'tahap_id' => $stage->id, 'putaran_id' => $stage->putaran_asal_id,
        'tahap_kompilasi' => $stage->tahap_proses === TahapProses::TindakLanjut ? 'tindak_lanjut' : 'tanggapan',
        'hasil_kompilasi' => 'Kompilasi '.$butir->butir_snp,
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $butir->reviews()->latest('id')->firstOrFail();
}

function snpWorkflowDecide(User $actor, SnpReview $review, string $status, array $extra = []): void
{
    test()->actingAs($actor)->patch(route('snp.reviu.update', $review), $extra + [
        'status' => $status, 'hasil_review' => 'Keputusan reviu', 'tanggal_reviu' => '2025-12-10',
        'nomor_surat_direksi' => 'DIR/PUTARAN/'.$review->id,
        'jatuh_tempo_tl' => now('Asia/Jakarta')->addDays(14)->toDateString(),
    ])->assertRedirect()->assertSessionHasNoErrors();
}

test('halaman SNP memakai ulang hasil cek skema dan peran dalam satu permintaan', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $butir] = snpWorkflowLetter();
    snpWorkflowCompile($admin, $butir, $butir->tahapAktif);

    $snp = DB::connection('mysql_snp');
    $main = DB::connection('mysql');
    $snp->enableQueryLog();
    $main->enableQueryLog();

    foreach (['tanggapan', 'kompilasi', 'reviu'] as $page) {
        $snp->flushQueryLog();
        $main->flushQueryLog();
        $this->actingAs($admin)->get(route('snp.'.$page.'.index'))
            ->assertOk()->assertSee($record->nomor_surat);

        $schemaChecks = collect($snp->getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'pragma_table_xinfo') && str_contains($query['query'], 'tb_butir_snp'));
        $superAdminChecks = collect($main->getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'is_universal') && in_array('super_admin', $query['bindings'], true));

        expect($schemaChecks->count())->toBe(1, $page)
            ->and($superAdminChecks->count())->toBe(1, $page);
    }

    $admin->roleTypes()->detach();
    $this->get(route('snp.kompilasi.index'))->assertForbidden();
});

test('Kompilasi SNP memuat ringkasan dahulu dan membatasi rincian sesuai surat, filter dan akses', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $submitted, $pending] = snpWorkflowLetter();
    snpWorkflowInput($admin, $submitted, $submitted->tahapAktif);
    snpWorkflowCompile($admin, $submitted, $submitted->fresh()->tahapAktif, ['nomor_surat_direksi' => 'DIR/RINCIAN-UJI']);
    $other = workflowButir('snp');
    $index = 'snp.kompilasi.index';

    $snp = DB::connection('mysql_snp');
    $snp->enableQueryLog();
    $this->actingAs($admin)->get(route($index))->assertOk()
        ->assertSee('data-snp-surat-detail="'.$record->id.'"', false)
        ->assertSee('1 dari 3 butir dikompilasi')->assertDontSee('DIR/RINCIAN-UJI')->assertDontSee($submitted->id_butir_snp);
    $summaryQueries = collect($snp->getQueryLog())->pluck('query')->implode('\n');
    expect($summaryQueries)->not->toContain('tb_tanggapan', 'tb_tindak_lanjut', 'tb_review');

    $rincian = $this->getJson(route($index, ['rincian_surat' => [$record->id]]))->assertOk()
        ->assertJsonCount(1, 'surat')->json('surat.'.$record->id);
    expect($rincian)->toContain($submitted->id_butir_snp, $pending->id_butir_snp, 'DIR/RINCIAN-UJI', 'Edit Data Surat')
        ->not->toContain($other->id_butir_snp);

    $batch = $this->getJson(route($index, ['rincian_surat' => [$record->id, $other->record->id]]))
        ->assertOk()->assertJsonCount(2, 'surat');
    expect($batch->json('surat.'.$other->record->id))->toContain($other->id_butir_snp);

    $filtered = $this->getJson(route($index, ['rincian_surat' => [$record->id], 'status' => 'dalam_proses_reviu_dewas']))
        ->assertOk()->json('surat.'.$record->id);
    expect($filtered)->toContain($submitted->id_butir_snp)->not->toContain($pending->id_butir_snp);

    $this->get(route($index, ['keyword' => $record->nomor_surat]))->assertOk()
        ->assertSee('DIR/RINCIAN-UJI')->assertSee($submitted->id_butir_snp);
    $this->getJson(route($index, ['rincian_surat' => $record->id]))->assertUnprocessable();
    $this->actingAs(workflowUser('viewer_djsn'))
        ->getJson(route($index, ['rincian_surat' => [$record->id]]))->assertForbidden();
});

test('Reviu SNP memuat rincian hanya untuk surat dan komite yang diminta', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $first, $otherCommittee] = snpWorkflowLetter();
    DB::table('tb_komite')->insert(['id' => 2, 'nama_komite' => 'Komite lain']);
    $otherCommittee->butirPics()->where('jenis_pic', 'komite')->update(['komite_id' => 2]);
    $second = workflowButir('snp');
    snpWorkflowCompile($admin, $first, $first->tahapAktif, ['hasil_kompilasi' => 'Bahan Rincian Reviu']);
    snpWorkflowCompile($admin, $otherCommittee, $otherCommittee->tahapAktif, ['hasil_kompilasi' => 'Bahan Komite Lain']);
    snpWorkflowCompile($admin, $second, $second->tahapAktif);
    $index = 'snp.reviu.index';

    $snp = DB::connection('mysql_snp');
    $snp->enableQueryLog();
    $this->actingAs(workflowUser('pic_snp'))->get(route($index))->assertOk()
        ->assertSee('data-snp-surat-detail="'.$record->id.'"', false)
        ->assertSee('1 butir')
        ->assertDontSee($first->id_butir_snp)
        ->assertDontSee('Bahan Rincian Reviu');
    $summaryQueries = collect($snp->getQueryLog())->pluck('query')->implode("\n");
    expect($summaryQueries)->not->toContain('tb_tanggapan', 'tb_tindak_lanjut', 'tb_kompilasi_bahan', 'hasil_kompilasi', 'hasil_review');

    $batch = $this->getJson(route($index, ['rincian_surat' => [$record->id, $second->record->id]]))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(2, 'surat');
    expect($batch->json('surat.'.$record->id))->toContain($first->id_butir_snp, 'Bahan Rincian Reviu')
        ->not->toContain($otherCommittee->id_butir_snp, 'Bahan Komite Lain', $second->id_butir_snp)
        ->and($batch->json('surat.'.$second->record->id))->toContain($second->id_butir_snp);
    $this->getJson(route($index, ['rincian_surat' => [$record->id], 'komite_id' => 2]))->assertOk()->assertJsonCount(0, 'surat');

    $this->get(route($index, ['keyword' => $first->id_butir_snp]))->assertOk()->assertSee('Bahan Rincian Reviu');
    $this->actingAs(workflowUser('viewer_djsn'))
        ->getJson(route($index, ['rincian_surat' => [$record->id]]))->assertForbidden();
});

test('SNP menyimpan tiga memo PIC dan mengambil nomor surat Direksi dari kompilasi butir terkait', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $butir] = snpWorkflowLetter();
    $memos = collect([1, 2, 3])->map(function (int $unitId) use ($butir): array {
        if ($unitId !== 1) {
            DB::table('tb_unit_kerja')->insert(['id' => $unitId, 'direktorat_id' => 1, 'nama_unit' => 'PIC '.$unitId]);
            $butir->butirPics()->create(['jenis_pic' => 'pendukung', 'unit_kerja_id' => $unitId]);
        }
        $actor = workflowUser('pic_snp');
        $actor->komite()->detach();
        $actor->unitKerja()->sync([$unitId => ['status' => 'active']]);
        $pic = $butir->butirPics()->where('unit_kerja_id', $unitId)->sole();
        $data = [
            'butir_pic_id' => $pic->id,
            'isi' => 'Tanggapan PIC '.$unitId,
            'deliverables' => 'Bukti PIC '.$unitId,
            'nomor_surat_direksi' => 'MEMO/PIC/'.$unitId,
            'tanggal_surat_direksi' => '2026-10-21',
            'perihal_memo' => 'Perihal PIC '.$unitId,
            'batas_waktu' => '2026-11-04',
        ];

        $this->actingAs($actor)->post(route('snp.tanggapan.store', $butir), $data)->assertRedirect()->assertSessionHasNoErrors();

        return [$actor, $data];
    });

    [$pic, $data] = $memos->last();
    $third = $butir->tanggapanUnit()->where('unit_kerja_id', 3)->sole();
    $this->actingAs($pic)->patch(route('snp.tanggapan.update', $third), ['perihal_memo' => 'Perihal PIC 3 diperbarui'] + $data)
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($third->fresh()->perihal_memo)->toBe('Perihal PIC 3 diperbarui');
    $this->get(route('snp.tanggapan.index'))->assertOk()
        ->assertSee('Nomor Memo')->assertSee('Tanggal Memo dari Direksi')->assertSee('Perihal Memo');

    DB::table('tb_unit_kerja')->insert(['id' => 4, 'direktorat_id' => 1, 'nama_unit' => 'Sekretariat Badan', 'kode_unit' => 'SBD']);
    $sbd = workflowUser('admin_snp');
    $type = DB::table('tb_type')->insertGetId(['code' => 'snp', 'name' => 'SNP']);
    DB::table('tb_role_type')->where('name', 'admin_snp')->update(['type_id' => $type]);
    $sbd->unitKerja()->sync([4 => ['status' => 'active']]);
    $details = $this->actingAs($sbd)->getJson(route('snp.kompilasi.index', ['rincian_surat' => [$record->id]]))
        ->assertOk()->json('surat.'.$record->id);
    expect($details)->toContain('3 dari 3 unit telah menanggapi', 'MEMO/PIC/1', 'MEMO/PIC/2', 'MEMO/PIC/3',
        'Perihal PIC 3 diperbarui');
    $this->get(route('snp.kompilasi.index'))->assertOk()->assertSee('Nomor Surat Dari Direksi')->assertSee('Tanggal Surat');
    $review = snpWorkflowCompile($sbd, $butir, $butir->fresh()->tahapAktif, [
        'nomor_surat_direksi' => 'SURAT/DIR/01',
        'tanggal_surat' => '2026-11-05',
        'perihal_surat' => 'Tanggapan gabungan atas SNP',
    ]);
    $compilation = $review->kompilasiPutaran;
    expect($compilation->nomor_surat_direksi)->toBe('SURAT/DIR/01')
        ->and($compilation->tanggal_surat->toDateString())->toBe('2026-11-05')
        ->and($compilation->perihal_surat)->toBe('Tanggapan gabungan atas SNP')
        ->and($compilation->bahan()->count())->toBe(3)
        ->and($review->nomor_surat_direksi)->toBe('SURAT/DIR/01')
        ->and($record->fresh()->nomor_surat)->toBe('SNP-UJI-BUTIR');

    $dewas = workflowUser('pic_snp');
    $dewas->unitKerja()->detach();
    $this->actingAs($dewas)->get(route('snp.reviu.index', ['keyword' => $butir->id_butir_snp]))->assertOk()
        ->assertSee('Nomor Surat dari Direksi yang Akan Direviu SURAT/DIR/01')
        ->assertSee('Nomor Surat Reviu')->assertSee('Tanggal Surat Reviu')->assertSee('Perihal Surat')
        ->assertSee('Memo Reviu (Komite Kepada Ketua Dewas)');
    $this->patchJson(route('snp.reviu.update', $review), [
        'status' => 'belum_ditanggapi',
        'hasil_review' => 'Pemeriksaan atas surat yang dikompilasi',
        'nomor_surat_reviu' => 'SURAT/REV/01',
        'tanggal_surat_reviu' => '2026-11-06',
        'perihal_surat' => 'Hasil reviu komite',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $saved = $review->fresh();
    expect($saved->nomor_surat_direksi)->toBe('SURAT/DIR/01')
        ->and($saved->nomor_surat_reviu)->toBe('SURAT/REV/01')
        ->and($saved->tanggal_surat_reviu->toDateString())->toBe('2026-11-06')
        ->and($saved->perihal_surat)->toBe('Hasil reviu komite')
        ->and($saved->tanggal_reviu)->toBeNull();

    $this->patchJson(route('snp.reviu.update', $review), [
        'status' => 'tindak_lanjut_sesuai',
        'hasil_review' => 'Hasil dari Dewas',
        'nomor_surat_direksi' => 'NOMOR/YANG/DIGANTI',
        'tanggal_reviu' => '2026-11-07',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $saved = $review->fresh();
    expect($saved->nomor_surat_direksi)->toBe('SURAT/DIR/01')
        ->and($saved->tanggal_surat_reviu->toDateString())->toBe('2026-11-06')
        ->and($saved->tanggal_reviu->toDateString())->toBe('2026-11-07');

    $this->actingAs($admin)->patchJson(route('snp.reviu.correct', $review), [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($saved),
        'nomor_surat_direksi' => 'NOMOR/KOREKSI',
        'tanggal_surat_reviu' => '2026-11-06',
        'perihal_surat' => 'Perihal surat reviu dikoreksi',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($review->fresh()->nomor_surat_direksi)->toBe('SURAT/DIR/01')
        ->and($review->fresh()->tanggal_reviu->toDateString())->toBe('2026-11-07')
        ->and($review->fresh()->perihal_surat)->toBe('Perihal surat reviu dikoreksi');
});

test('hanya Super Admin dapat mengoreksi data surat Kompilasi yang sudah terkirim', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $butir, $other] = snpWorkflowLetter();
    snpWorkflowInput($admin, $butir, $butir->tahapAktif);
    $review = snpWorkflowCompile($admin, $butir, $butir->fresh()->tahapAktif);
    $otherReview = snpWorkflowCompile($admin, $other, $other->fresh()->tahapAktif, ['nomor_surat_direksi' => 'DIR/BUTIR-LAIN']);

    $compilation = $review->kompilasiPutaran;
    $snapshot = $compilation->salinan_konteks;
    $materials = $compilation->bahan()->sole()->salinan;
    $url = route('snp.kompilasi.surat.update', $compilation);
    $data = [
        'versi_surat' => $compilation->letterVersion(),
        'nomor_surat_direksi' => 'DIR/DIKOREKSI',
        'tanggal_surat' => '2025-12-14',
        'perihal_surat' => 'Tanggapan gabungan yang dikoreksi',
        'hasil_kompilasi' => 'Isi yang tidak boleh ditimpa',
        'status' => 'belum_dikompilasi',
    ];

    $details = route('snp.kompilasi.index', ['rincian_surat' => [$record->id]]);
    $adminDetails = $this->actingAs($admin)->getJson($details)->assertOk()->json('surat.'.$record->id);
    expect($adminDetails)->toContain('data-edit-compilation-letter', 'Edit Data Surat');
    DB::table('tb_unit_kerja')->where('id', 1)->update(['kode_unit' => 'SBD']);
    $sbd = workflowUser('admin_snp');
    $type = DB::table('tb_type')->insertGetId(['code' => 'snp', 'name' => 'SNP']);
    DB::table('tb_role_type')->where('name', 'admin_snp')->update(['type_id' => $type]);
    expect($sbd->canCreateSnpKompilasi())->toBeTrue();
    $sbdDetails = $this->actingAs($sbd)->getJson($details)->assertOk()->json('surat.'.$record->id);
    expect($sbdDetails)->not->toContain('data-edit-compilation-letter');
    $this->patchJson($url, $data)->assertForbidden();
    expect($compilation->fresh()->nomor_surat_direksi)->toBeNull();

    $this->actingAs($admin)->patch($url, $data)
        ->assertRedirect(route('snp.kompilasi.index', ['keyword' => $record->nomor_surat]))
        ->assertSessionHasNoErrors();

    $corrected = $compilation->fresh();
    expect($corrected->nomor_surat_direksi)->toBe('DIR/DIKOREKSI')
        ->and($corrected->tanggal_surat->toDateString())->toBe('2025-12-14')
        ->and($corrected->perihal_surat)->toBe('Tanggapan gabungan yang dikoreksi')
        ->and($corrected->hasil_kompilasi)->toBe($compilation->hasil_kompilasi)
        ->and($corrected->status)->toBe('dalam_proses_reviu_dewas')
        ->and($corrected->salinan_konteks)->toBe($snapshot)
        ->and($corrected->bahan()->sole()->salinan)->toBe($materials)
        ->and($review->fresh()->status)->toBe($review->status)
        ->and($review->fresh()->nomor_surat_direksi)->toBe('DIR/DIKOREKSI')
        ->and($otherReview->fresh()->nomor_surat_direksi)->toBe('DIR/BUTIR-LAIN');
    $this->get(route('snp.reviu.index', ['keyword' => $butir->id_butir_snp]))->assertOk()
        ->assertSee('Nomor Surat dari Direksi yang Akan Direviu DIR/DIKOREKSI');
    $audit = LogActivity::where('action', 'koreksi_data_surat_kompilasi')->sole();
    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->old_values['nomor_surat_direksi'])->toBeNull()
        ->and($audit->new_values['nomor_surat_direksi'])->toBe('DIR/DIKOREKSI');

    $this->patchJson($url, ['nomor_surat_direksi' => 'DIR/FORMULIR-LAMA'] + $data)
        ->assertUnprocessable()->assertJsonValidationErrors('versi_surat');
    expect($compilation->fresh()->nomor_surat_direksi)->toBe('DIR/DIKOREKSI');
});

test('SNP A, B dan C menempuh jumlah putaran berbeda melalui formulir aktif', function (): void {
    config(['sidewas.alur_revisi_enabled' => false, 'sidewas.reviu_putaran_enabled' => false]);
    migrateSnpButirWorkflow();
    [$actor, $record, $a, $b, $c] = snpWorkflowLetter();
    DB::table('tb_unit_kerja')->insert(['id' => 2, 'nama_unit' => 'Unit B', 'kode_unit' => 'B', 'direktorat_id' => 1, 'status' => 'active']);
    $picB = $b->butirPics()->create(['jenis_pic' => 'pendukung', 'unit_kerja_id' => 2]);
    $initials = collect([$a, $b, $c])->map->tahapAktif;
    expect($initials->pluck('id')->unique()->count())->toBe(3)
        ->and($initials->every(fn (SuratTahap $stage) => $stage->jatuh_tempo !== null))->toBeTrue()
        ->and($record->fresh()->status)->toBe('proses');

    $this->actingAs($actor)->postJson(route('snp.tanggapan.store', $a), [
        'butir_pic_id' => $a->butirPics()->firstWhere('jenis_pic', 'utama')->id,
        'isi' => 'Nomor belum diisi', 'deliverables' => 'Bukti',
    ])->assertUnprocessable()->assertJsonValidationErrors('nomor_surat_direksi');
    expect($a->tanggapanUnit()->count())->toBe(0);
    snpWorkflowInput($actor, $a, $a->tahapAktif);
    $response = $a->tanggapanUnit()->sole();
    expect($response->nomor_surat_direksi)->toBe('DIR/ISIAN/'.$a->tahapAktif->id)
        ->and($response->tanggal_surat_direksi->toDateString())->toBe('2025-12-02')
        ->and($response->batas_waktu->toDateString())->toBe('2025-12-16')
        ->and($a->fresh()->tahapAktif->jatuh_tempo->toDateString())->toBe($initials->first()->jatuh_tempo->toDateString());
    $reviewA = snpWorkflowCompile($actor, $a, $a->tahapAktif);
    snpWorkflowDecide($actor, $reviewA, 'tindak_lanjut_sesuai');
    expect($a->fresh()->closed_review_id)->toBe($reviewA->id)
        ->and($record->fresh()->closed_at)->toBeNull()
        ->and($b->fresh()->tahap_aktif_id)->toBe($initials[1]->id)
        ->and($c->fresh()->tahap_aktif_id)->toBe($initials[2]->id);
    $dashboard = app(SnpDashboard::class)->snapshot(null, true)['entries'][$record->id];
    expect($dashboard['items']->pluck('state')->all())->toBe(['selesai', 'direksi', 'direksi']);

    $reviewB = snpWorkflowCompile($actor, $b, $b->tahapAktif);
    $reviewC = snpWorkflowCompile($actor, $c, $c->tahapAktif);
    $this->patchJson(route('snp.reviu.update', $reviewB), [
        'status' => 'tindak_lanjut_belum_sesuai', 'hasil_review' => 'Perlu tindak lanjut',
        'jatuh_tempo_tl' => now('Asia/Jakarta')->addDays(14)->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors('nomor_surat_direksi');
    expect($b->fresh()->tahap_aktif_id)->toBe($initials[1]->id);
    snpWorkflowDecide($actor, $reviewB, 'tindak_lanjut_belum_sesuai');
    $b1 = $b->fresh()->tahapAktif;
    $otherDate = now('Asia/Jakarta')->addDays(20)->toDateString();
    snpWorkflowDecide($actor, $reviewC, 'tindak_lanjut_belum_sesuai', ['jatuh_tempo_tl' => $otherDate, 'alasan_jatuh_tempo' => 'Waktu untuk butir C']);
    $c1 = $c->fresh()->tahapAktif;
    $dates = app(SuratTanggalService::class);
    expect($c1->id)->not->toBe($b1->id)
        ->and($b1->nomor_putaran)->toBe(1)->and($c1->nomor_putaran)->toBe(1)
        ->and($b1->putaranAsal->nomor_surat_direksi)->toBe('DIR/PUTARAN/'.$reviewB->id)
        ->and($c1->putaranAsal->nomor_surat_direksi)->toBe('DIR/PUTARAN/'.$reviewC->id)
        ->and($dates->deadline($c1)->toDateString())->toBe($otherDate)
        ->and($dates->deadline($b1)->toDateString())->not->toBe($otherDate);

    $this->postJson(route('snp.tindak-lanjut.store'), [
        'butir_id' => $c->id, 'butir_pic_id' => $c->butirPics()->firstWhere('jenis_pic', 'utama')->id,
        'tahap_id' => $b1->id, 'isi' => 'Salah tahap', 'deliverables' => 'salah',
        'nomor_surat_direksi' => 'DIR/UJI', 'tanggal_surat_direksi' => '2025-12-02',
    ])->assertUnprocessable()->assertJsonValidationErrors('tahap_id');
    $this->get(route('snp.tindak-lanjut.index', ['status' => 'belum']))->assertOk()->assertSee($c->id_butir_snp)
        ->assertSee($b->id_butir_snp)->assertDontSee($a->id_butir_snp);
    $details = $this->getJson(route('snp.kompilasi.index', ['status' => 'belum_dikompilasi', 'rincian_surat' => [$record->id]]))
        ->assertOk()->json('surat.'.$record->id);
    expect($details)->toContain($b->id_butir_snp, $c->id_butir_snp)->not->toContain($a->id_butir_snp);

    $unitB = workflowUser('pic_snp');
    $unitB->unitKerja()->sync([2 => ['status' => 'active']]);
    $memoB = [
        'butir_id' => $b->id, 'butir_pic_id' => $picB->id, 'tahap_id' => $b1->id,
        'nomor_surat_direksi' => 'MEMO/PIC-B/01', 'tanggal_surat_direksi' => '2025-12-11', 'perihal_memo' => 'Perbaikan PIC B',
        'isi' => 'Jawaban lanjutan PIC B', 'deliverables' => 'Bukti B',
    ];
    $this->actingAs($unitB)->postJson(route('snp.tindak-lanjut.store'), array_diff_key($memoB, ['tanggal_surat_direksi' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors('tanggal_surat_direksi');
    $this->post(route('snp.tindak-lanjut.store'), $memoB)->assertRedirect()->assertSessionHasNoErrors();
    $inputB = $b->tindakLanjuts()->where('unit_kerja_id', 2)->sole();
    $this->patch(route('snp.tindak-lanjut.update', $inputB), [
        'tanggal_surat_direksi' => '2025-12-12', 'perihal_memo' => 'Perbaikan PIC B diperbarui',
    ] + $memoB)->assertRedirect()->assertSessionHasNoErrors();
    expect($inputB->fresh()->tanggal_surat_direksi->toDateString())->toBe('2025-12-12')
        ->and($inputB->fresh()->perihal_memo)->toBe('Perbaikan PIC B diperbarui');

    snpWorkflowInput($actor, $b, $b1);
    $reviewB1 = snpWorkflowCompile($actor, $b, $b1, [
        'nomor_surat_direksi' => 'DIR/TL/01', 'tanggal_surat' => '2025-12-13', 'perihal_surat' => 'Kompilasi memo putaran 1',
    ]);
    $preview = app(ReviuBahanPreviewService::class)->forReview($reviewB1, $actor);
    expect(collect($preview['responses'])->pluck('memo.nomor_surat_direksi')->sort()->values()->all())
        ->toBe(['DIR/ISIAN/'.$b1->id, 'MEMO/PIC-B/01'])
        ->and(collect($preview['responses'])->where('memo.nomor_surat_direksi', 'MEMO/PIC-B/01')->sole()['memo'])->toMatchArray([
            'perihal_memo' => 'Perbaikan PIC B diperbarui',
            'tanggal_surat_direksi' => '2025-12-12 00:00:00',
        ])
        ->and($reviewB1->kompilasiPutaran->perihal_surat)->toBe('Kompilasi memo putaran 1')
        ->and($reviewB1->kompilasiPutaran->tanggal_surat->toDateString())->toBe('2025-12-13')
        ->and($reviewB1->nomorSuratDireksiDariKompilasi())->toBe('DIR/TL/01');
    snpWorkflowDecide($actor, $reviewB1, 'tindak_lanjut_belum_sesuai', [
        'nomor_surat_direksi' => 'NOMOR/KELIRU', 'nomor_surat_reviu' => 'REV/TL/01', 'tanggal_surat_reviu' => '2025-12-14',
        'perihal_surat' => 'Hasil reviu putaran 1',
    ]);
    expect($reviewB1->fresh()->nomor_surat_direksi)->toBe('DIR/TL/01')
        ->and($reviewB1->fresh()->nomor_surat_reviu)->toBe('REV/TL/01')
        ->and($reviewB1->fresh()->tanggal_surat_reviu->toDateString())->toBe('2025-12-14')
        ->and($reviewB1->fresh()->tanggal_reviu)->toBeNull();
    $b2 = $b->fresh()->tahapAktif;
    expect($b2->nomor_putaran)->toBe(2)->and($c->fresh()->tahap_aktif_id)->toBe($c1->id)
        ->and($b2->putaranAsal->nomor_surat_direksi)->toBe('DIR/TL/01');
    $this->get(route('snp.tindak-lanjut.index'))->assertOk()
        ->assertSee('Tindak Lanjut Putaran 1')->assertSee('Tindak Lanjut Putaran 2')
        ->assertSee('0 dari 2 butir terisi');
    $reviewC1 = snpWorkflowCompile($actor, $c, $c1);
    $this->patch(route('snp.reviu.update', $reviewC1), [
        'status' => 'tidak_dapat_ditindaklanjuti', 'hasil_review' => 'Butir tidak bisa dilanjutkan',
        'nomor_surat_direksi' => 'DIR/C/01', 'tanggal_surat_reviu' => '2025-12-15',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($record->fresh()->status)->toBe('proses')
        ->and($reviewC1->fresh()->tanggal_reviu->toDateString())->toBe('2025-12-15');
    $this->get(route('snp.tindak-lanjut.index'))->assertOk()
        ->assertSee('Ditutup')->assertSee('0 dari 1 butir terisi');

    snpWorkflowInput($actor, $b, $b2);
    $last = snpWorkflowCompile($actor, $b, $b2, ['nomor_surat_direksi' => 'DIR/TL/02']);
    $preview = app(ReviuBahanPreviewService::class)->forReview($last, $actor);
    expect(collect($preview['responses'])->pluck('memo.nomor_surat_direksi')->all())->toBe(['DIR/ISIAN/'.$b2->id]);
    $this->patch(route('snp.reviu.update', $last), [
        'status' => 'tindak_lanjut_sesuai', 'hasil_review' => 'Perbaikan sesuai', 'tanggal_surat_reviu' => '2025-12-16',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($last->fresh()->tanggal_reviu->toDateString())->toBe('2025-12-16')
        ->and($last->fresh()->nomor_surat_direksi)->toBe('DIR/TL/02');
    expect($record->fresh()->status)->toBe('selesai')->and($record->fresh()->closed_review_id)->toBe($last->id)
        ->and($a->reviews()->count())->toBe(1)->and($b->reviews()->count())->toBe(3)->and($c->reviews()->count())->toBe(2);
    $this->get(route('snp.tindak-lanjut.index'))->assertOk()->assertSee('Tidak ada putaran aktif');
    $this->get(route('snp.perekaman', ['status' => 'selesai']))->assertOk()->assertSee('Selesai')->assertSee($record->nomor_surat);
    expect(app(WorkflowReadinessService::class)->inspect(['snp'])['modules']['snp']['issues'])->toBe([]);
});

test('migrasi membuka kembali butir yang ikut tertutup dan mempertahankan kompilasi pada tahap lama yang terarsip', function (): void {
    config(['sidewas.alur_revisi_enabled' => true, 'sidewas.reviu_putaran_enabled' => true]);
    [$actor, $record, $a, $b, $c] = snpWorkflowLetter();
    $initial = $record->fresh()->tahapAktif;
    $reviewA = snpWorkflowCompile($actor, $a, $initial);
    $pendingB = snpWorkflowCompile($actor, $b, $initial);
    $snapshot = $pendingB->kompilasiPutaran->salinan_konteks;
    snpWorkflowDecide($actor, $reviewA, 'tindak_lanjut_belum_sesuai');
    $oldFollowUp = $record->fresh()->tahapAktif;
    $conclusion = snpWorkflowCompile($actor, $a, $oldFollowUp);
    snpWorkflowDecide($actor, $conclusion, 'tindak_lanjut_sesuai');
    $old = $record->fresh();
    expect($old->isWorkflowClosed())->toBeTrue();

    migrateSnpButirWorkflow();
    $repaired = $record->fresh();
    expect($repaired->status)->toBe('proses')->and($repaired->closed_at)->toBeNull()
        ->and(json_decode($repaired->snp_alur_lama, true)['closed_review_id'])->toBe($conclusion->id)
        ->and($a->fresh()->closed_review_id)->toBe($conclusion->id)
        ->and($b->fresh()->tahap_aktif_id)->toBe($initial->id)
        ->and($c->fresh()->tahap_aktif_id)->toBe($initial->id)
        ->and($initial->fresh()->archived_at)->not->toBeNull()
        ->and($pendingB->kompilasiPutaran->fresh()->salinan_konteks)->toBe($snapshot);
    $filtered = $this->getJson(route('snp.reviu.index', ['status' => 'belum_ditanggapi', 'rincian_surat' => [$record->id]]))
        ->assertOk()->json('surat.'.$record->id);
    expect($filtered)->toContain($b->id_butir_snp);
    snpWorkflowDecide($actor, $pendingB, 'tindak_lanjut_belum_sesuai');
    expect($b->fresh()->tahapAktif->nomor_putaran)->toBe(1)
        ->and($b->fresh()->tahap_aktif_id)->not->toBe($oldFollowUp->id)
        ->and($c->fresh()->tahap_aktif_id)->toBe($initial->id)
        ->and($a->fresh()->closed_review_id)->toBe($conclusion->id);
    snpWorkflowInput($actor, $c, $initial);
    snpWorkflowDecide($actor, snpWorkflowCompile($actor, $c, $initial), 'tidak_dapat_ditindaklanjuti');
    migrateSnpButirWorkflow();
    expect($record->fresh()->status)->toBe('proses')->and($b->fresh()->tahapAktif->nomor_putaran)->toBe(1);
});

test('keputusan historis belum sesuai tanpa putaran lanjutan membuka tahap hanya untuk butir pemilik keputusan', function (): void {
    config(['sidewas.alur_revisi_enabled' => true, 'sidewas.reviu_putaran_enabled' => true]);
    [$actor, $record, $a, $b, $c] = snpWorkflowLetter();
    $initial = $record->fresh()->tahapAktif;
    $reviewA = snpWorkflowCompile($actor, $a, $initial);
    $reviewB = snpWorkflowCompile($actor, $b, $initial);
    $record->getConnection()->table('tb_review')->where('id', $reviewB->id)->update([
        'status' => 'tindak_lanjut_belum_sesuai', 'hasil_review' => 'Keputusan lama tanpa tahap lanjutan',
        'updated_at' => '2025-12-12 13:00:00', 'updated_by' => $actor->id,
    ]);
    snpWorkflowDecide($actor, $reviewA, 'tindak_lanjut_sesuai');

    migrateSnpButirWorkflow();
    migrateSnpButirWorkflow();
    $b1 = $b->fresh()->tahapAktif;
    expect($record->fresh()->status)->toBe('proses')->and($a->fresh()->closed_review_id)->toBe($reviewA->id)
        ->and($b1->butir_snp_id)->toBe($b->id)->and($b1->nomor_putaran)->toBe(1)
        ->and($b1->bukti_pemetaan['review_id'])->toBe($reviewB->id)->and($b1->jatuh_tempo)->toBeNull()
        ->and($c->fresh()->tahap_aktif_id)->toBe($initial->id)
        ->and($record->tahapanProses()->where('tahap_proses', 'tindak_lanjut')->count())->toBe(1);

    snpWorkflowInput($actor, $b, $b1);
    snpWorkflowDecide($actor, snpWorkflowCompile($actor, $b, $b1), 'tindak_lanjut_sesuai');
    expect($b->fresh()->closed_review_id)->not->toBeNull()->and($record->fresh()->status)->toBe('proses');
});

function snpCorrectionData(SnpReview $review, string $status, array $extra = []): array
{
    return $extra + [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($review->fresh()),
        'status' => $status,
        'nomor_surat_direksi' => 'DIR/KOREKSI/'.$review->id,
        'tanggal_reviu' => '2025-12-10',
        'jatuh_tempo_tl' => app(SuratTanggalService::class)->suggestedDate(),
    ];
}

test('Super Admin mengoreksi Close menjadi Tindak Lanjut hanya pada butir yang salah diputuskan', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $a, $b, $c] = snpWorkflowLetter();
    foreach ([$b, $c] as $other) {
        snpWorkflowDecide($admin, snpWorkflowCompile($admin, $other, $other->tahapAktif), 'tindak_lanjut_sesuai');
    }
    $review = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_sesuai');
    $compilation = $review->kompilasiPutaran->getRawOriginal();
    $beforeB = $b->fresh()->getRawOriginal();
    $beforeC = $c->fresh()->getRawOriginal();
    expect($record->fresh()->status)->toBe('selesai');

    $list = route('snp.reviu.index', ['keyword' => $a->id_butir_snp]);
    $correct = route('snp.reviu.correct', $review);
    $payload = snpCorrectionData($review, 'tindak_lanjut_belum_sesuai');
    $this->actingAs($admin)->get($list)->assertOk()->assertSee('Edit Reviu')->assertSee('data-edit-reviu', false);
    $this->actingAs(workflowUser('pic_snp'))->get($list)->assertOk()->assertDontSee('data-edit-reviu', false);
    $this->patchJson($correct, $payload)->assertForbidden();
    $this->actingAs($admin)->patchJson($correct, ['versi_reviu' => str_repeat('0', 64)] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->patchJson($correct, ['nomor_surat_direksi' => null] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('nomor_surat_direksi');

    $this->patch($correct, $payload)
        ->assertRedirect($list)->assertSessionHasNoErrors();
    $item = $a->fresh();
    expect($record->fresh()->status)->toBe('proses')
        ->and($record->fresh()->closed_review_id)->toBeNull()
        ->and($record->fresh()->closed_at)->toBeNull()
        ->and($item->closed_review_id)->toBeNull()
        ->and($item->closed_at)->toBeNull()
        ->and($item->tahapAktif->nomor_putaran)->toBe(1)
        ->and($item->tahapAktif->putaranAsal->nomor_surat_direksi)->toBe($payload['nomor_surat_direksi'])
        ->and($item->tahapAktif->jatuh_tempo->toDateString())->toBe($payload['jatuh_tempo_tl'])
        ->and($b->fresh()->getRawOriginal())->toBe($beforeB)
        ->and($c->fresh()->getRawOriginal())->toBe($beforeC)
        ->and($review->fresh()->status)->toBe('tindak_lanjut_belum_sesuai')
        ->and($review->fresh()->hasil_review)->toBe('Keputusan reviu')
        ->and($review->fresh()->tanggal_reviu)->toBeNull()
        ->and($review->kompilasiPutaran->fresh()->getRawOriginal())->toBe($compilation);

    $audit = LogActivity::where('action', 'koreksi_keputusan_reviu')->sole();
    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->old_values['review']['status'])->toBe('tindak_lanjut_sesuai')
        ->and($audit->new_values['review']['status'])->toBe('tindak_lanjut_belum_sesuai')
        ->and($audit->new_values['putaran_dibuka_id'])->toBe($item->tahapAktif->putaran_asal_id);

    snpWorkflowInput($admin, $item, $item->tahapAktif);
    expect($item->tindakLanjuts()->count())->toBe(1);
});

test('Super Admin memperbarui hasil, deliverables, lampiran dan tanggal tanpa memindahkan tahap butir', function (): void {
    migrateSnpButirWorkflow();
    Storage::fake('local');
    [$admin, $record, $a] = snpWorkflowLetter();
    $review = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_sesuai', [
        'deliverables' => 'Bukti awal',
        'dokumen' => UploadedFile::fake()->create('hasil-awal.pdf', 3, 'application/pdf'),
        'dokumen_memo' => UploadedFile::fake()->create('memo-awal.pdf', 4, 'application/pdf'),
    ]);
    $old = $review->fresh()->getRawOriginal();
    $beforeButir = $a->fresh()->getRawOriginal();
    $beforeLetter = $record->fresh()->getRawOriginal();
    $beforeCompilation = $review->kompilasiPutaran->getRawOriginal();

    $images = route('snp.reviu.images.store', $review);
    $this->actingAs(workflowUser('pic_snp'))->postJson($images, ['image' => UploadedFile::fake()->image('bukti.png')])
        ->assertUnprocessable();
    $image = $this->actingAs($admin)->postJson($images, ['image' => UploadedFile::fake()->image('bukti.png')])
        ->assertCreated()->json('url');

    $correct = route('snp.reviu.correct', $review);
    $this->patchJson($correct, [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($review->fresh()),
        'status' => $old['status'],
        'hasil_review' => 'Nomor surat kosong',
    ])->assertUnprocessable()->assertJsonValidationErrors('nomor_surat_direksi');
    expect($review->fresh()->getRawOriginal())->toBe($old);

    $this->patch($correct, [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($review->fresh()),
        'status' => $old['status'],
        'nomor_surat_direksi' => 'DIR/KOREKSI',
        'hasil_review' => SnpButirContent::PREFIX.'<p>Hasil yang sudah diperbaiki<img src="'.$image.'"></p>',
        'deliverables' => 'Bukti hasil koreksi',
        'dokumen' => UploadedFile::fake()->create('hasil-koreksi.pdf', 7, 'application/pdf'),
        'dokumen_memo' => UploadedFile::fake()->create('memo-koreksi.pdf', 8, 'application/pdf'),
        'tanggal_surat_reviu' => '2025-12-12',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $updated = $review->fresh();
    $content = app(SnpButirContent::class);
    expect($content->plain($updated->hasil_review))->toBe('Hasil yang sudah diperbaiki')
        ->and($content->images($updated->hasil_review)[0]['url'])->toBe($image)
        ->and($updated->deliverables)->toBe('Bukti hasil koreksi')
        ->and($updated->nomor_surat_direksi)->toBe('DIR/KOREKSI')
        ->and($updated->dokumen)->not->toBe($old['dokumen'])
        ->and($updated->dokumen_memo)->not->toBe($old['dokumen_memo'])
        ->and($updated->tanggal_reviu->toDateString())->toBe('2025-12-12')
        ->and($updated->tanggal_surat_reviu->toDateString())->toBe('2025-12-12')
        ->and($updated->status)->toBe($old['status'])
        ->and($a->fresh()->getRawOriginal())->toBe($beforeButir)
        ->and($record->fresh()->getRawOriginal())->toBe($beforeLetter)
        ->and($review->kompilasiPutaran->fresh()->getRawOriginal())->toBe($beforeCompilation);
    Storage::disk('public')->assertExists([$old['dokumen'], $old['dokumen_memo'], $updated->dokumen, $updated->dokumen_memo]);

    $audit = LogActivity::where('action', 'koreksi_keputusan_reviu')->sole();
    expect($audit->old_values['review'])->toBe($old)
        ->and($audit->new_values['review'])->toBe($updated->getRawOriginal())
        ->and($audit->new_values['putaran_dibuka_id'])->toBeNull();

    $this->patch($correct, [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($updated),
        'nomor_surat_direksi' => $updated->nomor_surat_direksi,
        'deliverables' => null,
        'lepas_dokumen_memo' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($review->fresh()->deliverables)->toBeNull()
        ->and($review->fresh()->dokumen_memo)->toBeNull()
        ->and($review->fresh()->dokumen)->toBe($updated->dokumen)
        ->and($review->fresh()->hasil_review)->toBe($updated->hasil_review);
    Storage::disk('public')->assertExists($updated->dokumen_memo);
});

test('koreksi lampiran riwayat lama bisa disimpan meski hasil atau tanggal reviu belum tercatat', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $a] = snpWorkflowLetter();
    $review = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    $review->newQuery()->whereKey($review->id)->update([
        'tahap_id' => null, 'status' => 'selesai_tuntas', 'hasil_review' => null,
    ]);
    $before = $a->fresh()->getRawOriginal();
    $correct = route('snp.reviu.correct', $review);
    $this->actingAs($admin)->get(route('snp.reviu.index', ['keyword' => $a->id_butir_snp]))
        ->assertOk()->assertSee('data-edit-reviu', false);
    $this->patch($correct, [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($review->fresh()),
        'hasil_review' => null,
        'nomor_surat_direksi' => 'DIR/RIWAYAT',
        'dokumen_memo' => UploadedFile::fake()->create('memo-arsip.pdf', 5, 'application/pdf'),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $updated = $review->fresh();
    expect($updated->hasil_review)->toBeNull()
        ->and($updated->nomor_surat_direksi)->toBe('DIR/RIWAYAT')
        ->and($updated->tanggal_reviu)->toBeNull()
        ->and($updated->status)->toBe('selesai_tuntas')
        ->and($a->fresh()->getRawOriginal())->toBe($before);
    Storage::disk('public')->assertExists($updated->dokumen_memo);
});

test('unggahan koreksi dilepas bila audit gagal dan reviu lama dipertahankan', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $a] = snpWorkflowLetter();
    $review = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_sesuai', [
        'dokumen' => UploadedFile::fake()->create('hasil-awal.pdf', 3, 'application/pdf'),
    ]);
    $old = $review->fresh()->getRawOriginal();
    $beforeButir = $a->fresh()->getRawOriginal();
    $beforeLetter = $record->fresh()->getRawOriginal();
    LogActivity::creating(function (LogActivity $log): void {
        if ($log->action === 'koreksi_keputusan_reviu') {
            throw new RuntimeException('Audit koreksi sengaja gagal');
        }
    });
    try {
        $this->patch(route('snp.reviu.correct', $review), snpCorrectionData($review, 'tindak_lanjut_belum_sesuai', [
            'hasil_review' => 'Perubahan sebelum kegagalan audit',
            'dokumen' => UploadedFile::fake()->create('hasil-gagal.pdf', 5, 'application/pdf'),
            'dokumen_memo' => UploadedFile::fake()->create('memo-gagal.pdf', 6, 'application/pdf'),
        ]))->assertStatus(500);
        expect($review->fresh()->getRawOriginal())->toBe($old)
            ->and($a->fresh()->getRawOriginal())->toBe($beforeButir)
            ->and($record->fresh()->getRawOriginal())->toBe($beforeLetter)
            ->and(Storage::disk('public')->allFiles())->toBe([$old['dokumen']]);
    } finally {
        LogActivity::flushEventListeners();
    }
});

test('koreksi membatalkan putaran kosong dan dapat membukanya kembali tanpa menambah nomor', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $a] = snpWorkflowLetter();
    $reviewAwal = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    snpWorkflowDecide($admin, $reviewAwal, 'tindak_lanjut_belum_sesuai');
    $putaranSatu = $a->fresh()->tahapAktif;
    $review = snpWorkflowCompile($admin, $a, $putaranSatu);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_belum_sesuai');
    $putaranDua = $a->fresh()->tahapAktif;
    $correct = route('snp.reviu.correct', $review);

    $this->patch($correct, snpCorrectionData($review, 'tidak_dapat_ditindaklanjuti'))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($a->fresh()->closed_review_id)->toBe($review->id)
        ->and($a->fresh()->tahap_aktif_id)->toBe($putaranSatu->id)
        ->and($putaranSatu->fresh()->archived_at)->toBeNull()
        ->and($putaranSatu->putaranAsal->fresh()->archived_at)->toBeNull()
        ->and($putaranDua->fresh()->archived_at)->not->toBeNull()
        ->and($putaranDua->putaranAsal->fresh()->archived_at)->not->toBeNull()
        ->and($putaranDua->riwayatTanggal()->reorder('id', 'desc')->firstOrFail()->jenis)->toBe(SuratTanggalService::FOLLOW_UP_CANCELLED);

    $newDate = now('Asia/Jakarta')->addDays(21)->toDateString();
    $this->patch($correct, snpCorrectionData($review, 'tindak_lanjut_belum_sesuai', [
        'jatuh_tempo_tl' => $newDate, 'alasan_jatuh_tempo' => 'Perlu waktu pemeriksaan tambahan.',
    ]))->assertRedirect()->assertSessionHasNoErrors();
    expect($a->fresh()->tahap_aktif_id)->toBe($putaranDua->id)
        ->and($putaranDua->fresh()->archived_at)->toBeNull()
        ->and($putaranDua->putaranAsal->fresh()->archived_at)->toBeNull()
        ->and($putaranDua->fresh()->jatuh_tempo->toDateString())->toBe($newDate)
        ->and($record->tahapanProses()->where('butir_snp_id', $a->id)->count())->toBe(3)
        ->and($putaranDua->riwayatTanggal()->pluck('jenis')->all())->toBe([
            'penetapan_tindak_lanjut', SuratTanggalService::FOLLOW_UP_CANCELLED, 'penetapan_tindak_lanjut',
        ]);

    snpWorkflowInput($admin, $a, $putaranDua->fresh());
    $this->patchJson($correct, snpCorrectionData($review, 'tindak_lanjut_sesuai', ['hasil_review' => 'Ditolak bersama status']))
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($review->fresh()->hasil_review)->toBe('Keputusan reviu');

    $reviewTerakhir = snpWorkflowCompile($admin, $a->fresh(), $putaranDua->fresh());
    snpWorkflowDecide($admin, $reviewTerakhir, 'tindak_lanjut_sesuai');
    $beforeButir = $a->fresh()->getRawOriginal();
    $beforeLastReview = $reviewTerakhir->fresh()->getRawOriginal();
    $this->patch($correct, [
        'versi_reviu' => app(SnpReviewCorrection::class)->version($review->fresh()),
        'hasil_review' => 'Revisi catatan putaran sebelumnya',
        'nomor_surat_direksi' => $review->fresh()->nomor_surat_direksi,
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($a->fresh()->getRawOriginal())->toBe($beforeButir)
        ->and($reviewTerakhir->fresh()->getRawOriginal())->toBe($beforeLastReview)
        ->and($review->fresh()->status)->toBe('tindak_lanjut_belum_sesuai')
        ->and($review->fresh()->hasil_review)->toBe('Revisi catatan putaran sebelumnya')
        ->and($a->tindakLanjuts()->count())->toBe(1);
});

test('reviu yang dikoreksi ke Belum Ditanggapi dapat diputuskan kembali oleh komite', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $a] = snpWorkflowLetter();
    $review = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_belum_sesuai');
    $existing = $a->fresh()->tahapAktif;

    $this->patch(route('snp.reviu.correct', $review), snpCorrectionData($review, 'belum_ditanggapi'))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($review->fresh()->status)->toBe('belum_ditanggapi')
        ->and($a->fresh()->tahap_aktif_id)->toBe($review->tahap_id)
        ->and($existing->fresh()->archived_at)->not->toBeNull();

    snpWorkflowDecide(workflowUser('pic_snp'), $review->fresh(), 'tindak_lanjut_belum_sesuai');
    expect($a->fresh()->tahap_aktif_id)->toBe($existing->id)
        ->and($existing->fresh()->archived_at)->toBeNull()
        ->and($record->fresh()->status)->toBe('proses');
});

test('reviu lama menampilkan nomor surat Direksi dari putaran lanjutan yang terkait', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $butir] = snpWorkflowLetter();
    $review = snpWorkflowCompile($admin, $butir, $butir->tahapAktif);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_belum_sesuai');
    $review->newQuery()->whereKey($review->id)->update(['nomor_surat_direksi' => null]);

    $this->get(route('snp.reviu.index', ['keyword' => $butir->id_butir_snp]))->assertOk()
        ->assertSee('Nomor Surat dari Direksi yang Akan Direviu DIR/PUTARAN/'.$review->id);
    expect($review->fresh()->nomor_surat_direksi)->toBeNull();
});

test('tombol Edit Reviu membuka formulir lengkap di browser', function (): void {
    migrateSnpButirWorkflow();
    [$admin, $record, $a] = snpWorkflowLetter();
    $review = snpWorkflowCompile($admin, $a, $a->tahapAktif);
    snpWorkflowDecide($admin, $review, 'tindak_lanjut_sesuai', [
        'deliverables' => 'Bukti awal',
        'dokumen_memo' => UploadedFile::fake()->create('memo-tes.pdf', 3, 'application/pdf'),
    ]);
    $page = $this->get(route('snp.reviu.index'))->assertOk();
    $details = $this->getJson(route('snp.reviu.index', ['rincian_surat' => [$record->id]]))->assertOk()->json('surat');
    $version = app(SnpReviewCorrection::class)->version($review->fresh());
    $review->newQuery()->whereKey($review->id)->update([
        'tahap_id' => null, 'status' => 'selesai_tuntas', 'hasil_review' => null, 'tanggal_reviu' => null,
        'nomor_surat_direksi' => null,
    ]);
    $historyPage = $this->get(route('snp.reviu.index', ['keyword' => $a->id_butir_snp]))->assertOk();
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $process = new Process(['node', base_path('tests/Unit/SuratTanggal.browser.mjs')], base_path());
    $process->setInput(json_encode([
        'module' => 'snp',
        'pages' => [[
            'kind' => 'correction-review',
            'html' => $page->getContent(),
            'details' => $details,
            'action' => route('snp.reviu.correct', $review, false),
            'suggestedDate' => app(SuratTanggalService::class)->suggestedDate(),
            'version' => $version,
            'letterNumber' => 'DIR/PUTARAN/'.$review->id,
            'memo' => route('snp.reviu.dokumen-memo', $review, false),
        ], [
            'kind' => 'correction-history',
            'html' => $historyPage->getContent(),
        ]],
        'css' => $manifest['resources/css/app.css']['file'],
        'snpCss' => $manifest['resources/css/snp.css']['file'],
        'js' => $manifest['resources/js/app.js']['file'],
    ], JSON_THROW_ON_ERROR));
    $process->setTimeout(60)->run();
    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});

test('API Monev menampilkan dan menerima kompilasi tanggapan awal tanpa tahap aktif', function (): void {
    migrateSnpButirWorkflow();
    DB::connection('mysql_snp')->statement('ALTER TABLE tb_tindak_lanjut ADD COLUMN jth_tempo DATE');
    [$actor, $record, $butir] = snpWorkflowLetter();
    DB::table('tb_unit_kerja')->where('id', 1)->update(['kode_unit' => 'SBD']);
    $actor->unitKerja()->sync([1 => ['status' => 'active']]);
    $butir->forceFill(['id_butir_snp' => '356/DP/062022-SNP.04', 'status' => 'proses', 'tahap_aktif_id' => null])->save();
    $butir->butirPics()->create(['jenis_pic' => 'komite', 'komite_id' => 1]);
    $butir->butirPics()->create(['jenis_pic' => 'utama', 'unit_kerja_id' => 1]);

    expect(app(KompilasiTahapService::class)->canCompile($actor, $butir->fresh()))->toBeTrue();

    $this->actingAs($actor, 'monev-snp');
    $detail = '/api/v1/monev/snp/detail?'.http_build_query([
        'status' => 'belum_dikompilasi', 'kata_kunci' => '356/DP/062022-SNP.04',
    ]);
    $this->getJson($detail)->assertOk()->assertJsonPath('kompilasi.total', 1)
        ->assertJsonPath('kompilasi.data.0.id_butir_snp', '356/DP/062022-SNP.04')
        ->assertJsonPath('kompilasi.data.0.tahap_id', null)
        ->assertJsonPath('kompilasi.data.0.tahap_proses', 'tanggapan_awal')
        ->assertJsonPath('kompilasi.data.0.boleh_kompilasi', true)
        ->assertJsonPath('kompilasi.data.0.jumlah_unit_mengisi', 0);
    expect($butir->fresh()->tahap_aktif_id)->toBeNull();

    $url = '/api/v1/monev/snp/butir/'.$butir->id.'/kompilasi';
    Storage::fake('local');
    $imageUrl = $this->post($url.'/gambar', [
        'tahap_kompilasi' => 'tanggapan',
        'image' => UploadedFile::fake()->image('hasil.png'),
    ], ['Accept' => 'application/json'])->assertCreated()->json('url');
    expect($butir->fresh()->tahap_aktif_id)->toBeNull();

    $payload = [
        'tahap_kompilasi' => 'tanggapan',
        'hasil_kompilasi' => '<!--snp-rich:v1--><p>Kompilasi uji tanpa isian unit</p><img src="'.$imageUrl.'" data-width="100">',
    ];
    $this->postJson($url, $payload)->assertCreated()->assertJsonPath('status', 'dalam_proses_reviu_dewas');
    $compilation = $butir->kompilasis()->sole();
    expect($compilation->hasil_kompilasi)->toContain($imageUrl);
    $this->getJson('/api/v1/monev/snp/detail?status=review_dewas')
        ->assertOk()->assertJsonPath('kompilasi.data.0.kompilasi_id', $compilation->id)
        ->assertJsonPath('kompilasi.data.0.gambar_kompilasi.0.width', 100);
    $imageReadUrl = '/api/v1/monev/snp/kompilasi/'.$compilation->id.'/gambar/';
    $this->get($imageReadUrl.'0')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get($imageReadUrl.'1')->assertNotFound();
    expect($butir->fresh()->tahap_aktif_id)->not->toBeNull();
    $this->getJson($detail)->assertOk()->assertJsonPath('kompilasi.total', 0);
    $this->postJson($url, $payload)->assertUnprocessable();
});
