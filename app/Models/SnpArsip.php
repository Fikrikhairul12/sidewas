<?php

namespace App\Models;

use App\Enums\SuratStatus;
use App\Services\SnpButirWorkflow;
use Database\Factories\SnpArsipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SnpArsip extends Model
{
    /** @use HasFactory<SnpArsipFactory> */
    use HasFactory;

    public const TAG = 'Arsip lama';

    public const SURAT_FIELDS = ['nomor_surat', 'tanggal_surat', 'periode_dewas', 'perihal_surat', 'cluster_id', 'sub_cluster_id'];

    protected $connection = 'mysql_snp';

    protected $table = 'tb_arsip_snp';

    protected $fillable = [
        'uuid', ...self::SURAT_FIELDS, 'butir', 'putaran', 'berkas', 'riwayat_belum_lengkap', 'status', 'versi', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_surat' => 'date',
            'butir' => 'array',
            'putaran' => 'array',
            'berkas' => 'array',
            'riwayat_belum_lengkap' => 'boolean',
            'versi' => 'integer',
        ];
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(SnpCluster::class, 'cluster_id');
    }

    public function subCluster(): BelongsTo
    {
        return $this->belongsTo(SnpSubCluster::class, 'sub_cluster_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function putaranPerButir(): array
    {
        return self::pisahkanPutaran($this->putaran ?? [], $this->butir ?? [], $this->berkas ?? []);
    }

    public static function pisahkanPutaran(array $putaran, array $butir, array $berkas): array
    {
        $keys = array_column($butir, 'key');
        $hasil = [];
        foreach ($putaran as $round) {
            if (! empty($round['butir_key'])) {
                $hasil[] = $round;

                continue;
            }
            $legacy = ! array_key_exists('butir_key', $round);
            $initial = $legacy && in_array($round['nomor_putaran'] ?? null, [0, '0'], true);
            $hasMetadata = filled($round['mulai'] ?? null) || filled($round['batas'] ?? null) || filled($round['nomor_surat_direksi'] ?? null);
            $owners = array_filter($keys, fn (string $key): bool => $initial
                || self::adaIsiPutaran($round, $key, $berkas)
                || $legacy && count($keys) === 1 && $hasMetadata);
            foreach ($owners as $key) {
                $hasil[] = array_replace($round, ['butir_key' => $key, 'riwayat' => [$key => $round['riwayat'][$key] ?? []]]);
            }
            if ($owners === [] && $hasMetadata) {
                $hasil[] = array_replace($round, ['butir_key' => null, 'riwayat' => []]);
            }
        }

        return $hasil;
    }

    public static function adaIsiPutaran(array $round, string $butirKey, array $berkas): bool
    {
        foreach (array_keys($berkas) as $slot) {
            if (str_starts_with($slot, $round['key'].'-'.$butirKey.'-')) {
                return true;
            }
        }
        $history = $round['riwayat'][$butirKey] ?? [];
        foreach (['kompilasi', 'reviu'] as $field) {
            if (collect($history[$field] ?? [])->contains(fn ($value): bool => filled($value))) {
                return true;
            }
        }

        return collect($history['isian'] ?? [])->contains(fn (array $item): bool => collect($item)->except('key')
            ->contains(fn ($value): bool => filled($value)));
    }

    public function keputusanButir(string $key, ?array $rounds = null): ?string
    {
        $last = collect($rounds ?? $this->putaranPerButir())->where('butir_key', $key)
            ->filter(fn (array $round): bool => filled($round['mulai'] ?? null) || filled($round['batas'] ?? null) || filled($round['nomor_surat_direksi'] ?? null)
                || self::adaIsiPutaran($round, $key, $this->berkas ?? []))
            ->sortBy(fn (array $round): int => (int) ($round['nomor_putaran'] ?? PHP_INT_MAX))->last();

        return $last['riwayat'][$key]['reviu']['status'] ?? null;
    }

    public function jumlahPutaranTindakLanjut(): int
    {
        return collect($this->putaranPerButir())->filter(fn (array $round): bool => filled($round['butir_key'] ?? null)
            && ! in_array($round['nomor_putaran'], [0, '0'], true))->count();
    }

    public function statusSuratArsip(): string
    {
        $rounds = $this->putaranPerButir();
        $butirs = $this->butir ?? [];

        return match (true) {
            $butirs === [] => SuratStatus::Draft->value,
            collect($butirs)->every(fn (array $butir): bool => SnpButirWorkflow::terminal($this->keputusanButir($butir['key'], $rounds))) => SuratStatus::Selesai->value,
            default => SuratStatus::Proses->value,
        };
    }

    public function belumLengkap(): bool
    {
        return $this->riwayat_belum_lengkap
            || blank($this->nomor_surat)
            || $this->tanggal_surat === null
            || blank($this->perihal_surat)
            || ! isset($this->berkas['dokumen-surat'])
            || $this->butir === [];
    }
}
