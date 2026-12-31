<?php

use App\Models\DeleteRequest;
use App\Models\LogActivity;
use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $port = filter_var(getenv('SIDEWAS_SNP_API_TEST_MYSQL_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false) {
        $this->markTestSkipped('Memerlukan MySQL lokal sementara. Atur SIDEWAS_SNP_API_TEST_MYSQL_PORT ke port server uji.');
    }

    $this->databases = [];
    $this->mysql = new PDO('mysql:host=127.0.0.1;port='.$port.';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach (['mysql', 'mysql_snp', 'mysql_djsn'] as $connection) {
        $database = 'sidewas_snp_api_test_'.bin2hex(random_bytes(8));
        $this->mysql->exec('CREATE DATABASE '.$database.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->databases[$connection] = $database;
        config(['database.connections.'.$connection => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port, 'database' => $database,
            'username' => 'root', 'password' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
        ]]);
        DB::purge($connection);
    }

    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
        'database.default' => 'mysql',
        'sidewas.reviu_putaran_enabled' => false,
        'sidewas.alur_revisi_enabled' => false,
    ]);
    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_06_101519_create_snp_tables.php',
        '2026_05_07_000000_create_main_custom_tables.php',
        '2026_06_03_093422_create_djsn_tables.php',
        '2026_10_21_134321_add_surat_putaran_foundation.php',
        '2026_10_21_141454_enable_snp_djsn_initial_letter_statuses.php',
        '2026_10_22_100320_add_snp_djsn_letter_closure_metadata.php',
        '2026_10_22_132318_add_unit_assignments_to_surat_putaran.php',
        '2026_10_23_094342_add_snp_djsn_process_stage_foundation.php',
        '2026_10_23_102718_add_snp_djsn_stage_unit_entries.php',
        '2026_10_23_131534_add_snp_djsn_compilation_snapshots.php',
        '2026_10_23_143129_add_snp_djsn_stage_deadline_audit.php',
        '2026_12_31_132356_add_snp_perekaman_notifications_and_workday_deadline.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
    config(['sidewas.reviu_putaran_enabled' => true, 'sidewas.alur_revisi_enabled' => true]);

    $schema = Schema::connection('mysql_snp');
    foreach (['tb_cluster', 'tb_sub_cluster'] as $table) {
        $schema->table($table, fn (Blueprint $blueprint) => $blueprint->string('status')->default('active'));
    }

    $snp = DB::connection('mysql_snp');
    $snp->table('tb_cluster')->insert([
        ['id' => 1, 'nama_cluster' => 'Klaster Uji', 'status' => 'active'],
        ['id' => 2, 'nama_cluster' => 'Klaster Arsip', 'status' => 'inactive'],
    ]);
    $snp->table('tb_sub_cluster')->insert([
        ['id' => 1, 'cluster_id' => 1, 'nama_sub_cluster' => 'Subklaster Uji', 'status' => 'active'],
        ['id' => 2, 'cluster_id' => 1, 'nama_sub_cluster' => 'Subklaster Arsip', 'status' => 'inactive'],
    ]);

    $this->actor = snpApiTestUser('moderator_snp');
    $this->token = str_repeat('a', 64);
    $this->headers = ['Authorization' => 'Bearer '.$this->token];
    config([
        'sidewas.snp_api.user_id' => $this->actor->id,
        'sidewas.snp_api.token_sha256' => hash('sha256', $this->token),
    ]);
});

afterEach(function () {
    foreach ($this->databases ?? [] as $connection => $database) {
        DB::purge($connection);
        if (preg_match('/\Asidewas_snp_api_test_[a-f0-9]{16}\z/', $database) === 1) {
            $this->mysql->exec('DROP DATABASE '.$database);
        }
    }
});

function snpApiTestUser(string $roleType): User
{
    $user = User::factory()->create(['status' => 'active']);
    $roleId = DB::table('tb_role')->insertGetId([
        'name' => $roleType,
        'display_name' => $roleType,
        'is_universal' => $roleType === 'super_admin',
    ]);
    $roleTypeId = DB::table('tb_role_type')->insertGetId(['role_id' => $roleId, 'name' => $roleType]);
    $user->roleTypes()->attach($roleTypeId, ['status' => 'active']);

    return $user;
}

function snpApiTestPayload(): array
{
    return [
        'nomor_surat' => 'UJI/API/01',
        'tanggal_surat' => '2026-11-26',
        'perihal_surat' => 'Surat uji integrasi API',
        'cluster_id' => 1,
        'sub_cluster_id' => 1,
    ];
}

test('API SNP mewajibkan token untuk akun SNP aktif dan tetap memisahkan login web', function () {
    $uri = '/api/v1/snp/surat';
    $this->get($uri)->assertUnauthorized()->assertJsonStructure(['message']);
    $this->getJson($uri, ['Authorization' => 'Bearer '.str_repeat('b', 64)])->assertUnauthorized();
    config(['sidewas.snp_api.token_sha256' => null]);
    $this->getJson($uri, $this->headers)->assertUnauthorized();
    config(['sidewas.snp_api.token_sha256' => hash('sha256', $this->token)]);

    $this->get('/snp/perekaman', $this->headers)->assertRedirect(route('login'));
    $this->actor->update(['status' => 'blocked']);
    $this->getJson($uri, $this->headers)->assertUnauthorized();
    $this->actor->update(['status' => 'active']);
    $this->actor->roleTypes()->detach();
    $this->getJson($uri, $this->headers)->assertUnauthorized();

    $superAdmin = snpApiTestUser('super_admin');
    config(['sidewas.snp_api.user_id' => $superAdmin->id]);
    $this->getJson($uri, $this->headers)->assertUnauthorized();

    $viewer = snpApiTestUser('viewer_snp');
    config(['sidewas.snp_api.user_id' => $viewer->id]);
    $this->getJson($uri, $this->headers)->assertOk();
    $this->postJson($uri, snpApiTestPayload(), $this->headers)->assertForbidden();
    expect(SnpRecord::count())->toBe(0);
});

test('API membaca dan menambah surat lewat MySQL SNP dengan validasi serta audit aktor', function () {
    $uri = '/api/v1/snp/surat';
    $legacy = SnpRecord::create(['nomor_surat' => 'ARSIP/API', 'status' => 'tuntas', 'dokumen' => 'arsip-pribadi.pdf']);
    $this->getJson($uri.'/'.$legacy->id, $this->headers)->assertOk()
        ->assertJsonPath('data.tanggal_surat', null)
        ->assertJsonPath('data.label_status', 'Tuntas (Alur Lama)')
        ->assertJsonMissingPath('data.dokumen')
        ->assertJsonMissingPath('data.created_by');
    $this->getJson('/api/v1/snp/klaster', $this->headers)->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 1)
        ->assertJsonCount(1, 'data.0.sub_klaster')
        ->assertJsonPath('data.0.sub_klaster.0.id', 1);

    $input = snpApiTestPayload();
    $this->postJson($uri, array_replace($input, ['sub_cluster_id' => 2]), $this->headers)->assertUnprocessable()
        ->assertJsonValidationErrors('sub_cluster_id');
    $this->postJson($uri, array_replace($input, ['nomor_surat' => str_repeat('A', 47)]), $this->headers)->assertUnprocessable()
        ->assertJsonValidationErrors('nomor_surat');
    $this->postJson($uri, $input + ['status' => 'tindak_lanjut_sesuai'], $this->headers)->assertUnprocessable();

    $created = $this->postJson($uri, $input, $this->headers)->assertCreated()
        ->assertJsonPath('data.nomor_surat', $input['nomor_surat'])
        ->assertJsonPath('data.tanggal_surat', $input['tanggal_surat'])
        ->assertJsonPath('data.status', 'draft');
    $id = $created->json('data.id');
    $created->assertHeader('Location', route('api.v1.snp.show', $id));
    $detail = $this->getJson($uri.'/'.$id, $this->headers)->assertOk();
    expect($detail->headers->get('Cache-Control'))->toContain('no-store');

    $record = SnpRecord::findOrFail($id);
    $activity = LogActivity::where('record_key', $record->id_snp)->where('action', 'create')->sole();
    expect($record->created_by)->toBe($this->actor->id)
        ->and($activity->user_id)->toBe($this->actor->id);
    $this->postJson($uri, $input, $this->headers)->assertConflict();

    $this->getJson($uri.'?status=draft&per_page=1', $this->headers)->assertOk()
        ->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.total', 1);
    $this->getJson($uri.'?status=tuntas', $this->headers)->assertOk()
        ->assertJsonPath('data.0.id', $legacy->id);
    $this->getJson($uri.'?per_page=51', $this->headers)->assertUnprocessable();
    $this->getJson('/api/v1/snp/ringkasan', $this->headers)->assertOk()
        ->assertJsonPath('data.total_surat', 2);
});

test('API SNP di MySQL menolak duplikat arsip dan menunggu giliran penyimpanan bersama', function () {
    (require database_path('migrations/2026_12_03_094640_create_snp_archive_tables.php'))->up();
    $payload = snpApiTestPayload();
    $uri = '/api/v1/snp/surat';
    $lock = hash('sha256', 'sidewas:snp:nomor-surat:'.$this->databases['mysql_snp']);
    $acquire = $this->mysql->prepare('SELECT GET_LOCK(?, 0)');
    $acquire->execute([$lock]);
    expect((int) $acquire->fetchColumn())->toBe(1);

    try {
        $this->postJson($uri, $payload, $this->headers)->assertUnprocessable()
            ->assertJsonValidationErrors('nomor_surat');
        SnpArsip::factory()->create([
            'nomor_surat' => strtolower($payload['nomor_surat']),
            'created_by' => $this->actor->id,
        ]);
    } finally {
        $release = $this->mysql->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lock]);
    }

    $this->postJson($uri, $payload, $this->headers)->assertConflict()
        ->assertJsonPath('message', 'Nomor surat sudah digunakan di Arsip SNP.');
    expect(SnpRecord::count())->toBe(0);
    $payload['nomor_surat'] .= '-BARU';
    $this->postJson($uri, $payload, $this->headers)->assertCreated();
});

test('edit dan hapus di MySQL mengikuti verifikasi dan persetujuan aplikasi', function () {
    $record = SnpRecord::create(snpApiTestPayload());
    $path = '/api/v1/snp/surat/'.$record->id;
    $this->patchJson($path, ['status' => 'terbit'], $this->headers)->assertUnprocessable();
    $this->patchJson($path, ['sub_cluster_id' => 2], $this->headers)->assertUnprocessable()
        ->assertJsonValidationErrors('sub_cluster_id');
    $accepted = $this->patchJson($path, ['perihal_surat' => 'Perihal setelah persetujuan'], $this->headers)
        ->assertAccepted()->assertJsonPath('data.status', 'pending_admin_verification');
    $update = DeleteRequest::findOrFail($accepted->json('data.id'));
    $accepted->assertHeader('Location', route('api.v1.snp.request-status', $update));
    expect($record->fresh()->perihal_surat)->toBe($record->perihal_surat)
        ->and($update->requested_by)->toBe($this->actor->id);
    $this->patchJson($path, ['perihal_surat' => 'Pengajuan ganda'], $this->headers)->assertConflict();
    $this->deleteJson($path, [], $this->headers)->assertConflict();

    $verifier = snpApiTestUser('admin_snp');
    $approver = snpApiTestUser('super_admin');
    $this->actingAs($verifier, 'web')->patch(route('administrasi.pengajuan.verify', $update))->assertRedirect();
    $this->actingAs($approver, 'web')->patch(route('administrasi.pengajuan.approve', $update))->assertRedirect();
    $this->getJson(route('api.v1.snp.request-status', $update), $this->headers)->assertOk()
        ->assertJsonPath('data.status', 'approved')->assertJsonMissingPath('data.reason');
    $this->getJson($path, $this->headers)->assertOk()->assertJsonPath('data.perihal_surat', 'Perihal setelah persetujuan');

    $accepted = $this->deleteJson($path, ['reason' => 'Data rangkap'], $this->headers)->assertAccepted()
        ->assertJsonPath('data.status', 'pending_admin_verification');
    $deletion = DeleteRequest::findOrFail($accepted->json('data.id'));
    expect($deletion->reason)->toBe('Penghapusan surat melalui API SNP. Data rangkap')
        ->and(SnpRecord::find($record->id))->not->toBeNull();
    $this->deleteJson($path, [], $this->headers)->assertConflict();
    $this->patchJson($path, ['perihal_surat' => 'Masih ada pengajuan hapus'], $this->headers)->assertConflict();

    $this->actingAs($verifier, 'web')->patch(route('administrasi.pengajuan.verify', $deletion))->assertRedirect();
    $this->actingAs($approver, 'web')->patch(route('administrasi.pengajuan.approve', $deletion))->assertRedirect();
    $this->getJson($path, $this->headers)->assertNotFound();
    $this->getJson(route('api.v1.snp.request-status', $deletion), $this->headers)->assertOk()->assertJsonPath('data.status', 'approved');
    expect(LogActivity::where('record_key', $record->id_snp)->pluck('action')->all())
        ->toContain('request_update', 'update', 'request_delete', 'approve_delete_request');

    Auth::forgetGuards();
    config(['sidewas.snp_api.user_id' => $verifier->id]);
    $this->getJson(route('api.v1.snp.request-status', $deletion), $this->headers)->assertNotFound();
});

test('API menjaga surat Close dan tetap mengizinkan pengajuan metadata surat historis tanpa klaster', function () {
    $closed = SnpRecord::create(snpApiTestPayload());
    DB::connection('mysql_snp')->table('tb_record')->where('id', $closed->id)->update(['closed_at' => now()]);
    $path = '/api/v1/snp/surat/'.$closed->id;
    $this->patchJson($path, ['perihal_surat' => 'Tidak dapat diubah'], $this->headers)->assertUnprocessable();
    $this->deleteJson($path, [], $this->headers)->assertUnprocessable();
    expect(DeleteRequest::count())->toBe(0);

    $legacy = SnpRecord::create(['nomor_surat' => 'HISTORIS/API']);
    $accepted = $this->patchJson('/api/v1/snp/surat/'.$legacy->id, ['perihal_surat' => 'Pembetulan arsip'], $this->headers)->assertAccepted();
    $update = DeleteRequest::findOrFail($accepted->json('data.id'));
    $this->actingAs(snpApiTestUser('admin_snp'), 'web')->patch(route('administrasi.pengajuan.verify', $update))->assertRedirect();
    $this->actingAs(snpApiTestUser('super_admin'), 'web')->patch(route('administrasi.pengajuan.approve', $update))->assertRedirect();
    expect($legacy->fresh()->perihal_surat)->toBe('Pembetulan arsip')
        ->and($legacy->fresh()->cluster_id)->toBeNull();
});
