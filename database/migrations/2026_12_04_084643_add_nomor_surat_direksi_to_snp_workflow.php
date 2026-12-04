<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['tb_tanggapan', 'tb_tindak_lanjut', 'tb_surat_putaran'];

    protected $connection = 'mysql_snp';

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::connection($this->getConnection())->table($tableName, function (Blueprint $table): void {
                $table->string('nomor_surat_direksi')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::connection($this->getConnection())->table($tableName, function (Blueprint $table): void {
                $table->dropColumn('nomor_surat_direksi');
            });
        }
    }
};
