<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MonevSnpReadService;
use App\Services\SnpDashboard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonevSnpReadTest extends TestCase
{
    public function test_monitoring_counts_visible_items_before_applying_the_status_filter(): void
    {
        config(['database.connections.mysql_snp' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql_snp');
        $db = DB::connection('mysql_snp');
        $db->statement('CREATE TABLE tb_butir_snp (id INTEGER, butir_snp TEXT)');
        $db->statement('CREATE TABLE tb_record (id INTEGER, dokumen TEXT, dokumen_memo TEXT)');
        $db->table('tb_butir_snp')->insert(['id' => 1, 'butir_snp' => '<p>Isi SNP</p>']);
        $db->table('tb_record')->insert(['id' => 10, 'dokumen' => 'private.pdf']);

        $user = new class extends User
        {
            public function canCreateSnpKompilasi(): bool
            {
                return false;
            }

            public function unitKerjaIds(): array
            {
                return [1];
            }

            public function komiteIds(): array
            {
                return [];
            }
        };

        $dashboard = \Mockery::mock(SnpDashboard::class);
        $dashboard->shouldReceive('snapshot')->once()->with(null)->andReturn(['entries' => collect([
            ['items' => collect([
                ['record_id' => 10, 'state' => 'kompilasi', 'unit_ids' => [1], 'committee_ids' => [],
                    'butir' => (object) ['id' => 1, 'id_snp' => 'SNP', 'id_butir_snp' => 'BUTIR-1']],
                ['record_id' => 10, 'state' => 'reviu', 'unit_ids' => [1], 'committee_ids' => []],
                ['record_id' => 20, 'state' => 'direksi', 'unit_ids' => [2], 'committee_ids' => []],
            ])],
        ])]);

        $service = \Mockery::mock(MonevSnpReadService::class)->makePartial();
        $service->shouldReceive('countSnpCompilationsDueSoon')->once()->with($user)->andReturn(3);
        $result = $service->monitoring($user, $dashboard, 'kompilasi', 1);
        $this->assertSame(1, $result['ringkasan']['total_surat']);
        $this->assertSame(3, $result['ringkasan']['surat_jatuh_tempo_14_hari']);
        $this->assertSame(2, $result['ringkasan']['total_butir']);
        $this->assertSame(1, $result['ringkasan']['per_status']['reviu']);
        $this->assertSame(0, $result['ringkasan']['per_status']['direksi']);
        $this->assertFalse($result['filter_kode_unit_diterapkan']);
        $this->assertFalse($result['filter_kode_komite_diterapkan']);
        $this->assertSame(1, $result['jumlah_surat_hasil']);
        $this->assertSame(1, $result['butir']->total());
        $this->assertTrue($result['butir']->items()[0]['ada_dokumen']);
        $this->assertSame('Isi SNP', $result['butir']->items()[0]['butir_snp']);
    }

    public function test_monitoring_searches_visible_letters_and_plain_text_before_pagination(): void
    {
        $items = collect(range(1, 18))->map(function (int $id): array {
            $first = $id <= 15;

            return [
                'record_id' => $first ? 10 : $id + 4,
                'unit_ids' => [$id === 18 ? 2 : 1], 'committee_ids' => [],
                'state' => $id === 17 ? 'reviu' : 'kompilasi',
                'butir' => (object) [
                    'id' => $id,
                    'id_snp' => $first ? 'SNP-B0' : 'SNP-B',
                    'id_butir_snp' => 'BUTIR-'.$id,
                    'record' => (object) [
                        'nomor_surat' => $first ? 'B/210' : 'B/21',
                        'perihal_surat' => $first ? 'Umum' : '<p>Risiko &amp; Audit</p>',
                        'tanggal_surat' => now()->setDate(2026, 11, 30),
                    ],
                ],
            ];
        });

        $this->fakeMonitoringEndpoint($items);
        $db = DB::connection('mysql_snp');
        $db->table('tb_butir_snp')->insert(['id' => 16, 'butir_snp' => '<p class="rahasia">Evaluasi <b>Tahunan</b></p>']);
        $db->table('tb_record')->insert(['id' => 20, 'dokumen_memo' => 'memo.pdf']);

        $url = '/api/v1/monev/snp/monitoring?status=kompilasi';
        $this->getJson($url.'&kata_kunci=snp-')
            ->assertOk()->assertJsonPath('jumlah_surat_hasil', 2)
            ->assertJsonPath('butir.total', 16)->assertJsonCount(15, 'butir.data');

        $this->getJson($url.'&kata_kunci=b%2F210')->assertOk()
            ->assertJsonPath('jumlah_surat_hasil', 1)->assertJsonCount(15, 'butir.data');
        $this->getJson($url.'&kata_kunci=butir-1')->assertOk()
            ->assertJsonPath('butir.total', 1)->assertJsonPath('butir.data.0.butir_id', 1);

        foreach ([' SNP-b ', ' b/21 ', 'risiko & aud', 'tir-16', 'evaluasi tahunan'] as $term) {
            $this->getJson($url.'&kata_kunci='.urlencode($term))
                ->assertOk()->assertJsonPath('jumlah_surat_hasil', 1)
                ->assertJsonPath('ringkasan.total_butir', 17)->assertJsonPath('ringkasan.per_status.reviu', 1)
                ->assertJsonPath('butir.total', 1)->assertJsonPath('butir.data.0.butir_id', 16)
                ->assertJsonPath('butir.data.0.nomor_surat', 'B/21')
                ->assertJsonPath('butir.data.0.perihal_surat', 'Risiko & Audit')
                ->assertJsonPath('butir.data.0.tanggal_surat', '2026-11-30')
                ->assertJsonPath('butir.data.0.ada_dokumen_memo', true);
        }

        $this->getJson($url.'&kata_kunci=rahasia')->assertOk()
            ->assertJsonPath('jumlah_surat_hasil', 0)->assertJsonCount(0, 'butir.data');
        $this->getJson($url.'&kata_kunci='.str_repeat('a', 151))->assertUnprocessable()->assertJsonValidationErrors('kata_kunci');
    }

    public function test_monitoring_filters_by_pic_codes_within_visible_items_before_search_and_pagination(): void
    {
        $items = collect(range(1, 20))->map(static fn (int $id): array => [
            'record_id' => $id,
            'state' => $id === 20 ? 'reviu' : 'kompilasi',
            'unit_ids' => match ($id) {
                16, 18, 20 => [1, 35],
                17 => [1, 42],
                19 => [35],
                default => [1],
            },
            'committee_ids' => match ($id) {
                16, 17, 19, 20 => [8],
                18 => [9],
                default => [0],
            },
            'butir' => (object) [
                'id' => $id,
                'id_snp' => $id === 1 ? 'B/21' : 'B/21-'.$id,
                'id_butir_snp' => 'BUTIR-'.$id,
            ],
        ]);
        $this->fakeMonitoringEndpoint($items, [
            1 => (object) ['kode_unit' => 'SDW'],
            35 => (object) ['kode_unit' => ' SBD '],
            42 => (object) ['kode_unit' => 'HCP'],
        ], [0 => 'Tanpa Komite', 8 => ' KPMR ', 9 => 'KPMR2']);

        $url = '/api/v1/monev/snp/monitoring?status=kompilasi';
        $this->getJson($url.'&kode_unit[]=sbd')->assertOk()
            ->assertJsonPath('filter_kode_unit_diterapkan', true)->assertJsonPath('filter_kode_komite_diterapkan', false)
            ->assertJsonPath('butir.total', 2)->assertJsonPath('butir.data.1.butir_id', 18);
        $this->getJson($url.'&kode_komite=kpmr')->assertOk()
            ->assertJsonPath('filter_kode_unit_diterapkan', false)->assertJsonPath('filter_kode_komite_diterapkan', true)
            ->assertJsonPath('butir.total', 2)->assertJsonPath('butir.data.1.butir_id', 17);

        $this->getJson($url.'&'.http_build_query([
            'kode_unit' => [' sbd ', 'Hcp'], 'kode_komite' => ' kpmr ', 'kata_kunci' => 'B/21',
        ]))->assertOk()
            ->assertJsonPath('filter_kode_unit_diterapkan', true)->assertJsonPath('filter_kode_komite_diterapkan', true)
            ->assertJsonPath('ringkasan.total_butir', 19)->assertJsonPath('ringkasan.per_status.kompilasi', 18)
            ->assertJsonPath('jumlah_surat_hasil', 2)->assertJsonPath('butir.total', 2)
            ->assertJsonPath('butir.data.0.butir_id', 16)->assertJsonPath('butir.data.1.butir_id', 17);

        $this->getJson($url.'&kode_unit[]=SB')->assertOk()
            ->assertJsonPath('filter_kode_unit_diterapkan', true)->assertJsonPath('butir.total', 0);
        foreach (['KPM', 'Tanpa Komite'] as $code) {
            $this->getJson($url.'&kode_komite='.urlencode($code))->assertOk()
                ->assertJsonPath('filter_kode_komite_diterapkan', true)->assertJsonPath('butir.total', 0);
        }

        $this->getJson($url.'&kode_unit=SBD&kode_komite=')->assertUnprocessable()->assertJsonValidationErrors(['kode_unit', 'kode_komite']);
        $this->getJson($url.'&kode_unit[]=&kode_komite='.str_repeat('X', 101))
            ->assertUnprocessable()->assertJsonValidationErrors(['kode_unit.0', 'kode_komite']);
        $this->getJson($url.'&'.http_build_query(['kode_unit' => array_fill(0, 101, 'SBD')]))
            ->assertUnprocessable()->assertJsonValidationErrors('kode_unit');
    }

    private function fakeMonitoringEndpoint(Collection $items, array $units = [], array $committeeLabels = []): void
    {
        config(['database.connections.mysql_snp' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql_snp');
        $db = DB::connection('mysql_snp');
        $db->statement('CREATE TABLE tb_butir_snp (id INTEGER, butir_snp TEXT)');
        $db->statement('CREATE TABLE tb_record (id INTEGER, dokumen TEXT, dokumen_memo TEXT)');
        $user = \Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('canManageMonevSnpToken')->andReturnTrue();
        $user->shouldReceive('canCreateSnpKompilasi')->andReturnFalse();
        $user->shouldReceive('unitKerjaIds')->andReturn([1]);
        $user->shouldReceive('komiteIds')->andReturn([]);
        $this->actingAs($user, 'monev-snp');

        $this->mock(SnpDashboard::class)->shouldReceive('snapshot')->with(null)
            ->andReturn([
                'entries' => collect([['items' => $items]]),
                'units' => collect($units),
                'committeeLabels' => $committeeLabels,
            ]);
        $this->partialMock(MonevSnpReadService::class)->shouldReceive('countSnpCompilationsDueSoon')->with($user)->andReturn(3);
    }

    public function test_detail_keeps_follow_up_and_review_history_without_unit_responses(): void
    {
        config(['database.connections.mysql_snp' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql_snp');
        $db = DB::connection('mysql_snp');

        foreach ([
            'CREATE TABLE tb_record (id INTEGER, id_snp TEXT, tahap_aktif_id INTEGER, status TEXT, closed_at TEXT)',
            'CREATE TABLE tb_butir_snp (id INTEGER, id_snp TEXT, id_butir_snp TEXT, tahap_aktif_id INTEGER, closed_review_id INTEGER, status TEXT)',
            'CREATE TABLE tb_surat_tahap (id INTEGER, record_id INTEGER, butir_snp_id INTEGER, tahap_proses TEXT, archived_at TEXT, status_pemetaan TEXT, nomor_putaran INTEGER, tanggal_ditetapkan_at TEXT, jatuh_tempo TEXT)',
            'CREATE TABLE tb_kompilasi (id INTEGER, id_butir_snp TEXT, tahap_id INTEGER, tahap_kompilasi TEXT, status TEXT, status_bahan TEXT)',
            'CREATE TABLE tb_isian_unit_tahap (tahap_id INTEGER, butir_key TEXT, unit_kerja_id INTEGER, sumber_id INTEGER, tabel_sumber TEXT)',
            'CREATE TABLE tb_tanggapan (id INTEGER, id_butir_snp TEXT, submitted_after_close_at TEXT, tanggapan TEXT, deliverables TEXT)',
            'CREATE TABLE tb_tindak_lanjut (id INTEGER, id_butir_snp TEXT, submitted_after_close_at TEXT, tindak_lanjut TEXT, deliverables TEXT, jth_tempo TEXT)',
            "INSERT INTO tb_record VALUES (1, 'SNP', 10, 'proses', NULL)",
            "INSERT INTO tb_butir_snp VALUES (2, 'SNP', 'BUTIR', 11, NULL, 'proses')",
            "INSERT INTO tb_kompilasi VALUES (1, 'BUTIR', 10, 'tanggapan', 'dalam_proses_reviu_dewas', NULL)",
            "INSERT INTO tb_isian_unit_tahap VALUES (11, 'BUTIR', 1, 1, 'tb_tindak_lanjut')",
            "INSERT INTO tb_tindak_lanjut VALUES (1, 'BUTIR', NULL, 'Isian PIC', NULL, NULL)",
        ] as $sql) {
            $db->statement($sql);
        }

        $today = now('Asia/Jakarta')->toDateString();
        $db->table('tb_surat_tahap')->insert([
            'id' => 11, 'record_id' => 1, 'butir_snp_id' => 2, 'tahap_proses' => 'tindak_lanjut',
            'status_pemetaan' => 'terpetakan', 'nomor_putaran' => 1, 'tanggal_ditetapkan_at' => $today, 'jatuh_tempo' => $today,
        ]);

        config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql');
        DB::connection('mysql')->statement('CREATE TABLE tb_unit_kerja (id INTEGER, nama_unit TEXT, kode_unit TEXT)');

        foreach ([
            'ALTER TABLE tb_tanggapan ADD COLUMN dokumen TEXT',
            'ALTER TABLE tb_tindak_lanjut ADD COLUMN dokumen TEXT',
            'ALTER TABLE tb_kompilasi ADD COLUMN dokumen TEXT',
            'ALTER TABLE tb_kompilasi ADD COLUMN created_by INTEGER',
            'ALTER TABLE tb_kompilasi ADD COLUMN komite_id INTEGER',
            'ALTER TABLE tb_record ADD COLUMN nomor_surat TEXT',
            'ALTER TABLE tb_record ADD COLUMN tanggal_surat TEXT',
            'ALTER TABLE tb_record ADD COLUMN perihal_surat TEXT',
            'ALTER TABLE tb_record ADD COLUMN dokumen TEXT',
            'ALTER TABLE tb_record ADD COLUMN dokumen_memo TEXT',
            'ALTER TABLE tb_butir_snp ADD COLUMN butir_snp TEXT',
            'ALTER TABLE tb_surat_tahap ADD COLUMN penugasan_unit TEXT',
            'ALTER TABLE tb_kompilasi ADD COLUMN hasil_kompilasi TEXT',
            'ALTER TABLE tb_kompilasi ADD COLUMN deliverables TEXT',
            'ALTER TABLE tb_kompilasi ADD COLUMN salinan_konteks TEXT',
            'CREATE TABLE tb_butir_pic (id_butir_snp TEXT, jenis_pic TEXT, unit_kerja_id INTEGER, komite_id INTEGER)',
            "INSERT INTO tb_butir_pic VALUES ('BUTIR', 'utama', 1, NULL)",
        ] as $sql) {
            $db->statement($sql);
        }

        $db->table('tb_surat_tahap')->insert([
            'id' => 10, 'record_id' => 1, 'butir_snp_id' => null, 'tahap_proses' => 'tanggapan_awal',
            'status_pemetaan' => 'terpetakan', 'nomor_putaran' => 0, 'archived_at' => $today,
        ]);

        $user = new class extends User
        {
            public function canCreateSnpKompilasi(): bool
            {
                return false;
            }

            public function canAccessSnpReview(): bool
            {
                return false;
            }

            public function canAccessSnpKompilasi(): bool
            {
                return false;
            }

            public function unitKerjaIds(): array
            {
                return [1];
            }

            public function komiteIds(): array
            {
                return [];
            }
        };

        $service = app(MonevSnpReadService::class);
        $this->assertSame(1, $service->countSnpCompilationsDueSoon($user));
        $db->table('tb_surat_tahap')->where('id', 11)->update(['jatuh_tempo' => now('Asia/Jakarta')->addDays(14)->toDateString()]);
        $this->assertSame(1, $service->countSnpCompilationsDueSoon($user));
        $this->assertSame([11], $service->paginateKompilasiSnp($user, ['status' => 'jatuh_tempo_14_hari'])->pluck('tahap_id')->all());
        $db->table('tb_surat_tahap')->where('id', 11)->update(['jatuh_tempo' => now('Asia/Jakarta')->addDays(15)->toDateString()]);
        $this->assertSame(0, $service->countSnpCompilationsDueSoon($user));
        $this->assertSame(0, $service->paginateKompilasiSnp($user, ['status' => 'jatuh_tempo_14_hari'])->total());
        $db->table('tb_surat_tahap')->where('id', 11)->update(['jatuh_tempo' => $today]);
        $this->assertSame([11, 10], $service->paginateKompilasiSnp($user)->pluck('tahap_id')->all());
        $this->assertSame([10], $service->paginateKompilasiSnp($user, ['status' => 'review_dewas'])->pluck('tahap_id')->all());
        $this->assertSame([11], $service->paginateKompilasiSnp($user, ['status' => 'belum_dikompilasi'])->pluck('tahap_id')->all());
        $this->assertSame([11], $service->paginateKompilasiSnp($user, ['status' => 'tl_direksi'])->pluck('tahap_id')->all());

        $db->table('tb_butir_snp')->where('id', 2)->update(['closed_review_id' => 1]);
        $this->assertSame([10], $service->paginateKompilasiSnp($user, ['status' => 'tuntas'])->pluck('tahap_id')->all());
        $db->table('tb_butir_snp')->where('id', 2)->update(['closed_review_id' => null]);

        $db->table('tb_isian_unit_tahap')->where('tahap_id', 11)->delete();
        $rows = $service->paginateKompilasiSnp($user)->keyBy('tahap_id');
        $this->assertSame([11, 10], $rows->keys()->all());
        foreach ($rows as $row) {
            $this->assertSame(1, $row->jumlah_unit_pic);
            $this->assertSame(0, $row->jumlah_unit_mengisi);
            $this->assertTrue($row->isian_unit->isEmpty());
        }
        $db->table('tb_isian_unit_tahap')->insert([
            'tahap_id' => 11, 'butir_key' => 'BUTIR', 'unit_kerja_id' => 1, 'sumber_id' => 1, 'tabel_sumber' => 'tb_tindak_lanjut',
        ]);

        $db->table('tb_surat_tahap')->where('id', 11)->update(['butir_snp_id' => 3]);
        $this->assertSame([10], $service->paginateKompilasiSnp($user)->pluck('tahap_id')->all());
        $db->table('tb_butir_pic')->update(['unit_kerja_id' => 9]);
        $this->assertSame(0, $service->paginateKompilasiSnp($user)->total());
    }
}
