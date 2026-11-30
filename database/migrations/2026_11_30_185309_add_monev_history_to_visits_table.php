<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_kunjungan';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        $schema->table('visits', function (Blueprint $table): void {
            $table->unsignedBigInteger('destination_unit_id')->nullable()->change();
            $table->unsignedBigInteger('created_by_user_id')->nullable()->change();
        });

        if (! $schema->hasColumn('visits', 'monev_history')) {
            $schema->table('visits', fn (Blueprint $table) => $table->json('monev_history')->nullable());
        }
    }

    public function down(): void
    {
        if (DB::connection($this->connection)->table('visits')->whereNotNull('monev_history')->exists()) {
            throw new LogicException('Riwayat Monev yang sudah tercatat harus dipertahankan.');
        }

        Schema::connection($this->connection)->table('visits', function (Blueprint $table): void {
            $table->unsignedBigInteger('destination_unit_id')->nullable(false)->change();
            $table->unsignedBigInteger('created_by_user_id')->nullable(false)->change();
            $table->dropColumn('monev_history');
        });
    }
};
