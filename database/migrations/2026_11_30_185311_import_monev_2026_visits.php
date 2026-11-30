<?php

use App\Services\Kunjungan\MonevHistory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    protected $connection = 'mysql_kunjungan';

    public function up(): void
    {
        $disk = Storage::disk('local');
        $path = 'monev/2026.json';

        if (! $disk->exists($path)) {
            return;
        }

        $archive = json_decode($disk->get($path), true, flags: JSON_THROW_ON_ERROR);

        if (($archive['year'] ?? null) !== 2026 || ! is_array($archive['trips'] ?? null) || count($archive['trips']) !== 67) {
            throw new UnexpectedValueException('Sumber Monev 2026 harus berisi 67 perjalanan.');
        }

        app(MonevHistory::class)->import($archive);
    }

    public function down(): void
    {
        // Imported visits are production records. Keep them when rolling back code.
    }
};
