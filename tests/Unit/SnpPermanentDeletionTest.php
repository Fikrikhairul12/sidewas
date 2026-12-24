<?php

use App\Models\DeleteRequest;
use App\Models\LogActivity;
use App\Models\SnpRecord;
use App\Models\SuratRekonsiliasi;
use App\Models\SuratTahap;
use App\Models\SuratTanggalRiwayat;
use App\Services\SnpLetterNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function (): void {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
    (require database_path('migrations/2026_12_03_114520_add_independent_snp_butir_workflow.php'))->up();
    (require database_path('migrations/2026_12_24_162704_create_snp_permanent_deletions_table.php'))->up();
    Storage::fake('public');
});

function snpDeletionRequest(SnpRecord $record, string $upload): DeleteRequest
{
    Storage::disk('public')->put($upload, 'draf pengajuan');

    return DeleteRequest::create([
        'type_code' => 'snp',
        'database_name' => 'sidewas_snp',
        'table_name' => 'tb_record',
        'record_key' => $record->id_snp,
        'status' => 'pending_super_admin_approval',
        'reason' => json_encode(['action' => 'update_snp_perekaman', 'payload' => ['files' => ['dokumen' => ['path' => $upload]]]], JSON_THROW_ON_ERROR),
    ]);
}

test('Only a Super Admin can open or submit permanent deletion and must give the matching number and a reason', function (): void {
    $record = workflowButir('snp')->record;
    $route = route('snp.perekaman.destroy.permanent', $record);
    $payload = ['konfirmasi_nomor_surat' => $record->nomor_surat, 'alasan' => 'Bersihkan surat pengujian'];

    foreach (['admin_snp', 'moderator_snp', 'viewer_snp'] as $role) {
        $this->actingAs(workflowUser($role))->get(route('snp.perekaman'))->assertOk()
            ->assertDontSee('data-perekaman-permanent-delete', false);
        $this->deleteJson($route, $payload)->assertForbidden();
    }

    $this->actingAs(workflowUser('super_admin'))->get(route('snp.perekaman'))->assertOk()
        ->assertSee('data-perekaman-permanent-delete', false)
        ->assertSee($route, false);
    $this->deleteJson($route, ['konfirmasi_nomor_surat' => 'SURAT-LAIN', 'alasan' => 'Uji'])
        ->assertUnprocessable()->assertJsonValidationErrors('konfirmasi_nomor_surat');
    $this->deleteJson($route, ['konfirmasi_nomor_surat' => $record->nomor_surat, 'alasan' => '  '])
        ->assertUnprocessable()->assertJsonValidationErrors('alasan');

    expect($record->fresh())->not->toBeNull();
    $this->assertDatabaseCount('tb_snp_penghapusan_permanen', 0, 'mysql_snp');
});

test('A permanent deletion removes a compiled and closed SNP graph and its files with one reasoned audit entry', function (): void {
    $admin = workflowUser('super_admin');
    $this->actingAs($admin);
    $butir = workflowButir('snp')->fresh();
    $record = $butir->record;
    $initial = $butir->tahapAktif;
    $otherButir = workflowButir('snp')->fresh();
    $other = $otherButir->record;
    $db = DB::connection('mysql_snp');
    $shared = 'dokumen/surat-snp/bersama.pdf';
    $memo = 'dokumen/memo-snp/memo-hapus.pdf';
    $record->update(['dokumen' => $shared, 'dokumen_memo' => $memo]);
    $other->update(['dokumen' => $shared]);
    Storage::disk('public')->put($shared, 'masih digunakan oleh surat lain');
    Storage::disk('public')->put($memo, 'memo surat ini');

    $this->post(route('snp.tanggapan.store', $butir), [
        'butir_id' => $butir->id,
        'tahap_id' => $initial->id,
        'butir_pic_id' => $butir->butirPics()->firstWhere('jenis_pic', 'utama')->id,
        'isi' => 'Jawaban unit untuk surat uji.',
        'deliverables' => 'Bukti jawaban',
        'nomor_surat_direksi' => 'DIR/UJI/01',
        'tanggal_surat_direksi' => '2026-10-22',
        'batas_waktu' => '2026-11-05',
        'dokumen' => UploadedFile::fake()->create('jawaban.pdf', 1, 'application/pdf'),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post(route('snp.kompilasi.store', $butir), [
        'tahap_id' => $initial->id,
        'putaran_id' => $initial->putaran_asal_id,
        'tahap_kompilasi' => 'tanggapan',
        'hasil_kompilasi' => 'Hasil kompilasi resmi surat uji.',
        'dokumen' => UploadedFile::fake()->create('kompilasi.pdf', 1, 'application/pdf'),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $compilation = $butir->kompilasis()->sole();
    $review = $butir->reviews()->sole();
    $input = $butir->tanggapanUnit()->sole();
    $material = $compilation->bahan()->sole();
    $inputSlot = $db->table('tb_isian_unit_tahap')->where('tahap_id', $initial->id)->sole();
    $context = $compilation->salinan_konteks;
    $reviewFile = 'dokumen/reviu-snp/bukti-reviu.pdf';
    $db->table('tb_review')->where('id', $review->id)->update(['dokumen_memo' => $reviewFile]);
    Storage::disk('public')->put($reviewFile, 'bukti reviu');

    $extraButir = $record->butirSnp()->create(['butir_snp' => 'Butir kedua pada surat yang sama.']);
    $existingRound = $initial->putaran_asal_id;
    $followUpRound = $db->table('tb_surat_putaran')->insertGetId(['record_id' => $record->id, 'nomor_putaran' => 2]);
    $followUp = SuratTahap::factory()->forSurat($record)->tindakLanjut(2)->create([
        'putaran_asal_id' => $followUpRound, 'butir_snp_id' => $extraButir->id,
    ]);
    $followUpFile = 'dokumen/tindak-lanjut-snp/jawaban-putaran-2.pdf';
    Storage::disk('public')->put($followUpFile, 'bukti tindak lanjut');
    $followUpInput = $db->table('tb_tindak_lanjut')->insertGetId([
        'id_butir_snp' => $extraButir->id_butir_snp, 'tahap_id' => $followUp->id, 'putaran_id' => $followUpRound,
        'putaran_tl' => 2, 'tindak_lanjut' => 'Bukti putaran kedua.', 'dokumen' => $followUpFile,
    ]);
    $history = SuratTanggalRiwayat::factory()->forTahap($initial)->create(['kompilasi_id' => $compilation->id, 'review_id' => $review->id]);
    $reconciliation = SuratRekonsiliasi::factory()->forSurat($record)->create(['tahap_id' => $initial->id]);
    $db->table('tb_record')->where('id', $record->id)->update([
        'status' => 'selesai', 'closed_at' => now(), 'closed_review_id' => $review->id,
        'closed_putaran_id' => $existingRound, 'tahap_aktif_id' => $initial->id,
    ]);
    $db->table('tb_butir_snp')->where('id', $butir->id)->update(['closed_review_id' => $review->id, 'closed_at' => now()]);

    $localFiles = [
        data_get($context, 'surat.dokumen.path'), data_get($context, 'surat.dokumen_memo.path'),
        data_get($context, 'kompilasi.dokumen.path'), data_get($material->salinan, 'dokumen.path'),
        'snp-images/'.$record->id.'/'.Str::uuid().'.png',
    ];
    Storage::disk('local')->put($localFiles[4], 'gambar isi butir');
    $otherImage = 'snp-images/'.$other->id.'/'.Str::uuid().'.png';
    Storage::disk('local')->put($otherImage, 'gambar surat lain');
    $pendingUpload = 'dokumen/pending-edit-snp/hapus.pdf';
    $pending = snpDeletionRequest($record, $pendingUpload);
    $otherUpload = 'dokumen/pending-edit-snp/simpan.pdf';
    $otherRequest = snpDeletionRequest($other, $otherUpload);

    $this->get(route('snp.perekaman'))->assertOk()->assertSee(route('snp.perekaman.destroy.permanent', $record), false);
    $this->delete(route('snp.perekaman.destroy.permanent', $record), [
        'konfirmasi_nomor_surat' => $record->nomor_surat, 'alasan' => 'Surat ini hanya untuk pengujian.',
    ])->assertRedirect(route('snp.perekaman'))->assertSessionHas('success');

    foreach ([
        'tb_record' => [$record->id],
        'tb_butir_snp' => [$butir->id, $extraButir->id],
        'tb_tanggapan' => [$input->id],
        'tb_tindak_lanjut' => [$followUpInput],
        'tb_kompilasi' => [$compilation->id],
        'tb_kompilasi_bahan' => [$material->id],
        'tb_isian_unit_tahap' => [$inputSlot->id],
        'tb_review' => [$review->id],
        'tb_surat_tahap' => [$initial->id, $followUp->id],
        'tb_surat_putaran' => [$existingRound, $followUpRound],
        'tb_surat_tanggal_riwayat' => [$history->id],
        'tb_surat_rekonsiliasi' => [$reconciliation->id],
    ] as $table => $ids) {
        expect($db->table($table)->whereIn('id', $ids)->exists())->toBeFalse();
    }
    $this->assertDatabaseMissing('tb_butir_pic', ['id_butir_snp' => $butir->id_butir_snp], 'mysql_snp');
    expect($db->table('tb_surat_tahap')->where('record_id', $other->id)->count())->toBe(1)
        ->and($otherButir->fresh())->not->toBeNull()
        ->and($pending->fresh())->toBeNull()
        ->and($otherRequest->fresh())->not->toBeNull();

    Storage::disk('public')->assertMissing([$memo, $input->dokumen, $compilation->dokumen, $reviewFile, $followUpFile, $pendingUpload]);
    Storage::disk('public')->assertExists([$shared, $otherUpload]);
    Storage::disk('local')->assertMissing($localFiles);
    Storage::disk('local')->assertExists($otherImage);
    $log = LogActivity::query()->where('action', 'delete_permanent')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->record_key)->toBe($record->id_snp)
        ->and($log->new_values['alasan'])->toBe('Surat ini hanya untuk pengujian.')
        ->and($log->new_values['jumlah_butir'])->toBe(2);
    expect($db->table('tb_snp_penghapusan_permanen')->where('record_id', $record->id)->value('selesai_at'))->not->toBeNull();
});

test('Deletion rejects an inconsistent pointer from a different letter before touching data or storage', function (): void {
    $this->actingAs(workflowUser('super_admin'));
    $butir = workflowButir('snp')->fresh();
    $record = $butir->record;
    $other = workflowButir('snp')->record;
    $path = 'dokumen/surat-snp/masih-ada.pdf';
    $record->update(['dokumen' => $path]);
    Storage::disk('public')->put($path, 'arsip');
    DB::connection('mysql_snp')->table('tb_record')->where('id', $other->id)
        ->update(['tahap_aktif_id' => $butir->tahap_aktif_id]);

    $this->deleteJson(route('snp.perekaman.destroy.permanent', $record), [
        'konfirmasi_nomor_surat' => $record->nomor_surat, 'alasan' => 'Uji penghapusan',
    ])->assertUnprocessable()->assertJsonValidationErrors('konfirmasi_nomor_surat');
    $this->assertDatabaseHas('tb_record', ['id' => $other->id, 'tahap_aktif_id' => $butir->tahap_aktif_id], 'mysql_snp');
    $this->assertDatabaseHas('tb_record', ['id' => $record->id], 'mysql_snp');
    $this->assertDatabaseCount('tb_snp_penghapusan_permanen', 0, 'mysql_snp');
    Storage::disk('public')->assertExists($path);
});

test('An incomplete file removal can be retried after commit without duplicating the audit', function (): void {
    $this->actingAs(workflowUser('super_admin'));
    $record = SnpRecord::create(['nomor_surat' => 'SNP/UJI/RETRY', 'dokumen' => 'dokumen/surat-snp/ulang.pdf']);
    $workingDisk = Storage::disk('public');
    $workingDisk->put($record->dokumen, 'lampiran yang tersisa');
    $failingDisk = Mockery::mock($workingDisk);
    $failingDisk->shouldReceive('delete')->once()->with($record->dokumen)->andReturn(false);
    Storage::set('public', $failingDisk);

    $this->delete(route('snp.perekaman.destroy.permanent', $record), [
        'konfirmasi_nomor_surat' => $record->nomor_surat, 'alasan' => 'Uji pemulihan lampiran',
    ])->assertRedirect()->assertSessionHas('error');
    $this->assertDatabaseMissing('tb_record', ['id' => $record->id], 'mysql_snp');
    $this->assertDatabaseHas('tb_snp_penghapusan_permanen', ['record_id' => $record->id, 'selesai_at' => null], 'mysql_snp');
    $workingDisk->assertExists($record->dokumen);

    Storage::set('public', $workingDisk);
    $this->artisan('snp:selesaikan-penghapusan')->assertExitCode(0);
    $this->artisan('snp:selesaikan-penghapusan')->assertExitCode(0);
    $workingDisk->assertMissing($record->dokumen);
    expect(LogActivity::query()->where('action', 'delete_permanent')->count())->toBe(1)
        ->and(DB::connection('mysql_snp')->table('tb_snp_penghapusan_permanen')->where('record_id', $record->id)->value('selesai_at'))->not->toBeNull();
});

test('A number can be reused after any pending requests for the deleted letter have been cleared', function (): void {
    $this->actingAs(workflowUser('super_admin'));
    $record = SnpRecord::create(['nomor_surat' => 'SNP/UJI/ULANG']);
    $pending = snpDeletionRequest($record, 'dokumen/pending-edit-snp/nomor-ulangan.pdf');
    DB::unprepared("
        CREATE TRIGGER fail_snp_audit BEFORE INSERT ON tb_log_activity
        WHEN NEW.action = 'delete_permanent'
        BEGIN
            SELECT RAISE(ABORT, 'Uji penyimpanan log gagal');
        END
    ");
    try {
        $this->delete(route('snp.perekaman.destroy.permanent', $record), [
            'konfirmasi_nomor_surat' => $record->nomor_surat, 'alasan' => 'Uji sinkronisasi pengajuan',
        ])->assertRedirect()->assertSessionHas('error');
        expect($pending->fresh())->not->toBeNull()
            ->and(app(SnpLetterNumber::class)->conflict($record->nomor_surat))->toContain('sedang dibersihkan');
    } finally {
        DB::statement('DROP TRIGGER fail_snp_audit');
    }

    $this->artisan('snp:selesaikan-penghapusan')->assertExitCode(0);
    expect($pending->fresh())->toBeNull()
        ->and(app(SnpLetterNumber::class)->conflict($record->nomor_surat))->toBeNull();
});
