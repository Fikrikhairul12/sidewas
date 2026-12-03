<?php

use App\Enums\TahapProses;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpReview;
use App\Models\SuratTahap;
use App\Models\User;
use App\Services\SnpDashboard;
use App\Services\SuratTanggalService;
use App\Services\WorkflowReadinessService;
use Illuminate\Support\Facades\Storage;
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
        'jatuh_tempo_tl' => now('Asia/Jakarta')->addDays(14)->toDateString(),
    ])->assertRedirect()->assertSessionHasNoErrors();
}

test('SNP A, B dan C menempuh jumlah putaran berbeda melalui formulir aktif', function (): void {
    config(['sidewas.alur_revisi_enabled' => false, 'sidewas.reviu_putaran_enabled' => false]);
    migrateSnpButirWorkflow();
    [$actor, $record, $a, $b, $c] = snpWorkflowLetter();
    $initials = collect([$a, $b, $c])->map->tahapAktif;
    expect($initials->pluck('id')->unique()->count())->toBe(3)
        ->and($initials->every(fn (SuratTahap $stage) => $stage->jatuh_tempo !== null))->toBeTrue()
        ->and($record->fresh()->status)->toBe('proses');

    snpWorkflowInput($actor, $a, $a->tahapAktif);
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
    snpWorkflowDecide($actor, $reviewB, 'tindak_lanjut_belum_sesuai');
    $b1 = $b->fresh()->tahapAktif;
    $otherDate = now('Asia/Jakarta')->addDays(20)->toDateString();
    snpWorkflowDecide($actor, $reviewC, 'tindak_lanjut_belum_sesuai', ['jatuh_tempo_tl' => $otherDate, 'alasan_jatuh_tempo' => 'Waktu untuk butir C']);
    $c1 = $c->fresh()->tahapAktif;
    $dates = app(SuratTanggalService::class);
    expect($c1->id)->not->toBe($b1->id)
        ->and($b1->nomor_putaran)->toBe(1)->and($c1->nomor_putaran)->toBe(1)
        ->and($dates->deadline($c1)->toDateString())->toBe($otherDate)
        ->and($dates->deadline($b1)->toDateString())->not->toBe($otherDate);

    $this->postJson(route('snp.tindak-lanjut.store'), [
        'butir_id' => $c->id, 'butir_pic_id' => $c->butirPics()->firstWhere('jenis_pic', 'utama')->id,
        'tahap_id' => $b1->id, 'isi' => 'Salah tahap', 'deliverables' => 'salah',
    ])->assertUnprocessable();
    $this->get(route('snp.tindak-lanjut.index', ['status' => 'belum']))->assertOk()->assertSee($c->id_butir_snp)
        ->assertSee($b->id_butir_snp)->assertDontSee($a->id_butir_snp);
    $this->get(route('snp.kompilasi.index', ['status' => 'belum_dikompilasi']))->assertOk()->assertDontSee($a->id_butir_snp);

    snpWorkflowInput($actor, $b, $b1);
    snpWorkflowDecide($actor, snpWorkflowCompile($actor, $b, $b1), 'tindak_lanjut_belum_sesuai');
    $b2 = $b->fresh()->tahapAktif;
    expect($b2->nomor_putaran)->toBe(2)->and($c->fresh()->tahap_aktif_id)->toBe($c1->id);
    snpWorkflowDecide($actor, snpWorkflowCompile($actor, $c, $c1), 'tidak_dapat_ditindaklanjuti');
    expect($record->fresh()->status)->toBe('proses');

    $last = snpWorkflowCompile($actor, $b, $b2);
    snpWorkflowDecide($actor, $last, 'tindak_lanjut_sesuai');
    expect($record->fresh()->status)->toBe('selesai')->and($record->fresh()->closed_review_id)->toBe($last->id)
        ->and($a->reviews()->count())->toBe(1)->and($b->reviews()->count())->toBe(3)->and($c->reviews()->count())->toBe(2);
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
    $this->get(route('snp.reviu.index', ['status' => 'belum_ditanggapi']))->assertOk()->assertSee($b->id_butir_snp);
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
