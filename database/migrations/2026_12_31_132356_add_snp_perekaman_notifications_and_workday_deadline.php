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
        $schema->table('tb_record', function (Blueprint $table): void {
            $table->date('tenggat_tanggapan_awal')->nullable();
        });

        $schema->create('tb_notifikasi_perekaman', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('record_id')->constrained('tb_record')->cascadeOnDelete();
            $table->string('email', 254);
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['record_id', 'email']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('tb_notifikasi_perekaman');
        $schema->table('tb_record', function (Blueprint $table): void {
            $table->dropColumn('tenggat_tanggapan_awal');
        });
    }
};
