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

        if (! $schema->hasColumn('tb_record', 'periode_dewas')) {
            $schema->table('tb_record', fn (Blueprint $table) => $table->string('periode_dewas', 9)->nullable());
        }

        if (! $schema->hasColumn('tb_review', 'tanggal_reviu')) {
            $schema->table('tb_review', fn (Blueprint $table) => $table->date('tanggal_reviu')->nullable());
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        if ($schema->hasColumn('tb_review', 'tanggal_reviu')) {
            $schema->table('tb_review', fn (Blueprint $table) => $table->dropColumn('tanggal_reviu'));
        }

        if ($schema->hasColumn('tb_record', 'periode_dewas')) {
            $schema->table('tb_record', fn (Blueprint $table) => $table->dropColumn('periode_dewas'));
        }
    }
};
