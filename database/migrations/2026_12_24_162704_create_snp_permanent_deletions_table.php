<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_snp';

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('tb_snp_penghapusan_permanen', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('record_id')->unique();
            $table->string('id_snp', 50);
            $table->string('nomor_surat')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->text('alasan');
            $table->json('rincian');
            $table->json('pekerjaan')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('selesai_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('tb_snp_penghapusan_permanen');
    }
};
