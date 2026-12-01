<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_kunjungan';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);
        $pic = collect($schema->getColumns('visits'))->firstWhere('name', 'pic_unit_kerja_id');

        if ($pic['nullable'] ?? false) {
            return;
        }

        $schema->table('visits', function (Blueprint $table): void {
            $table->unsignedBigInteger('pic_unit_kerja_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep the nullable PIC from the original schema for stored historical visits.
    }
};
