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
        $schema->table('tb_tanggapan', function (Blueprint $table): void {
            $table->string('perihal_memo')->nullable();
        });
        $schema->table('tb_kompilasi', function (Blueprint $table): void {
            $table->string('nomor_surat_direksi')->nullable();
            $table->date('tanggal_surat')->nullable();
            $table->string('perihal_surat')->nullable();
        });
        $schema->table('tb_review', function (Blueprint $table): void {
            $table->string('nomor_surat_reviu')->nullable();
            $table->date('tanggal_surat_reviu')->nullable();
            $table->string('perihal_surat')->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('tb_review', fn (Blueprint $table) => $table->dropColumn(['nomor_surat_reviu', 'tanggal_surat_reviu', 'perihal_surat']));
        $schema->table('tb_kompilasi', fn (Blueprint $table) => $table->dropColumn(['nomor_surat_direksi', 'tanggal_surat', 'perihal_surat']));
        $schema->table('tb_tanggapan', fn (Blueprint $table) => $table->dropColumn('perihal_memo'));
    }
};
