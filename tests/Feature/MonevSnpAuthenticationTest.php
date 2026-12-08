<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MonevSnpAuthenticationTest extends TestCase
{
    public function test_monev_api_and_profile_require_authentication(): void
    {
        foreach ([
            ['GET', '/api/v1/monev/snp/akun'],
            ['GET', '/api/v1/monev/snp/monitoring'],
            ['GET', '/api/v1/monev/snp/detail'],
            ['POST', '/api/v1/monev/snp/butir/73/kompilasi'],
            ['GET', '/api/v1/monev/snp/lampiran/surat/25/dokumen'],
            ['GET', '/api/v1/monev/snp/kompilasi/19/lampiran/surat'],
            ['POST', '/profile/monev-snp-token'],
            ['DELETE', '/profile/monev-snp-token'],
        ] as [$method, $path]) {
            $this->json($method, $path)->assertUnauthorized();
        }
    }

    public function test_token_identifies_its_active_owner_and_can_expire(): void
    {
        config(['database.connections.mysql' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('mysql');

        Schema::connection('mysql')->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
        });

        $migration = require database_path('migrations/2026_12_03_120000_create_monev_snp_tokens_table.php');
        $migration->up();

        $db = DB::connection('mysql');
        $db->table('users')->insert(['id' => 22, 'status' => 'active']);
        $expired = str_repeat('a', 64);
        $active = str_repeat('b', 64);
        $db->table('monev_snp_tokens')->insert([
            'user_id' => 22,
            'token_hash' => hash('sha256', $expired),
            'expires_at' => now()->subDay(),
        ]);

        $this->withToken($expired)->getJson('/api/v1/monev/snp/akun')->assertUnauthorized();

        $db->table('monev_snp_tokens')->where('user_id', 22)->update([
            'token_hash' => hash('sha256', $active),
            'expires_at' => now()->addDay(),
        ]);

        $this->withToken($active)->getJson('/api/v1/monev/snp/akun')->assertOk()->assertExactJson(['user_id' => 22]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    }
}
