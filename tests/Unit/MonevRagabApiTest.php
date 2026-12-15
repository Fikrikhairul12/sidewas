<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonevRagabApiTest extends TestCase
{
    public function test_monitoring_and_detail_are_scoped_to_the_users_pic_units(): void
    {
        config(['database.connections.mysql_ragab' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $db = DB::connection('mysql_ragab');
        $db->statement('create table tb_record (id integer, id_ragab text, nomor_surat text)');
        $db->statement('create table tb_butir_ragab (id integer primary key, id_ragab text, id_butir_ragab text, status text)');
        $db->statement('create table tb_butir_pic (id_butir_ragab text, jenis_pic text, unit_kerja_id integer)');
        $db->statement("insert into tb_record values (1, 'R1', 'R-01')");
        $db->statement("insert into tb_butir_ragab values (1, 'R1', 'R1.01', 'terbit'), (2, 'R1', 'R1.02', 'terbit')");
        $db->statement("insert into tb_butir_pic values ('R1.01', 'unit', 7), ('R1.02', 'unit', 8)");

        $user = new class extends User
        {
            public function canManageMonevSnpToken(): bool
            {
                return true;
            }

            public function canAccessRagabTindakLanjut(): bool
            {
                return true;
            }

            public function canCreateRagabPerekaman(): bool
            {
                return false;
            }

            public function unitKerjaIds(): array
            {
                return [7];
            }
        };
        $user->forceFill(['id' => 9]);
        $this->actingAs($user, 'monev-snp');

        $this->getJson('/api/v1/monev/ragab/monitoring?status=terbit&kata_kunci=R-01')->assertOk()
            ->assertJsonPath('ringkasan.butir', 1)->assertJsonPath('butir.data.0.kode', 'R1.01')->assertJsonCount(1, 'butir.data');
        $this->getJson('/api/v1/monev/ragab/butir/2')->assertNotFound();
        $this->getJson('/api/v1/monev/ragab/butir/2/lampiran/surat/2')->assertNotFound();
    }
}
