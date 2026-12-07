<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_snp';

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('tb_review', function (Blueprint $table): void {
            $table->string('nomor_surat_direksi')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('tb_review', function (Blueprint $table): void {
            $table->dropColumn('nomor_surat_direksi');
        });
    }
};
