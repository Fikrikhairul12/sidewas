<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('monev_snp_tokens', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('monev_snp_tokens');
    }
};
