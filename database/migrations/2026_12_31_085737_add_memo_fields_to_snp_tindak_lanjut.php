<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_snp';

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('tb_tindak_lanjut', function (Blueprint $table): void {
            $table->date('tanggal_surat_direksi')->nullable();
            $table->string('perihal_memo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('tb_tindak_lanjut', function (Blueprint $table): void {
            $table->dropColumn(['tanggal_surat_direksi', 'perihal_memo']);
        });
    }
};
