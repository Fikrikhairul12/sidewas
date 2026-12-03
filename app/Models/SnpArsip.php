<?php

namespace App\Models;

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
        'uuid', ...self::SURAT_FIELDS, 'butir', 'putaran', 'berkas', 'riwayat_belum_lengkap', 'versi', 'created_by', 'updated_by',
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
