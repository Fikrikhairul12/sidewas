<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_snp';

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->create('tb_arsip_snp', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('nomor_surat')->nullable()->unique();
            $table->date('tanggal_surat')->nullable()->index();
            $table->string('periode_dewas', 9)->nullable();
            $table->text('perihal_surat')->nullable();
            $table->unsignedBigInteger('cluster_id')->nullable();
            $table->unsignedBigInteger('sub_cluster_id')->nullable();
            $table->json('butir');
            $table->json('putaran');
            $table->json('berkas');
            $table->boolean('riwayat_belum_lengkap')->default(false);
            $table->unsignedInteger('versi')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });

        $schema->create('tb_arsip_snp_riwayat', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('arsip_id')->constrained('tb_arsip_snp');
            $table->unsignedInteger('versi');
            $table->unsignedBigInteger('user_id');
            $table->string('nama_pengubah');
            $table->json('data');
            $table->timestamp('created_at');
            $table->unique(['arsip_id', 'versi']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('tb_arsip_snp_riwayat');
        $schema->dropIfExists('tb_arsip_snp');
    }
};
