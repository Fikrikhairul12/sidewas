<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSuratPutaran;
use App\Models\Concerns\SyncsSuratAwalStatus;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SnpTanggapan extends Model
{
    use BelongsToSuratPutaran;
    use SyncsSuratAwalStatus;
    use TracksUser;

    public const MEMO_FIELDS = ['nomor_surat_direksi', 'tanggal_surat_direksi', 'perihal_memo'];

    protected $connection = 'mysql_snp';

    protected $table = 'tb_tanggapan';

    protected $fillable = [
        'putaran_id',
        'tahap_id',
        'unit_kerja_id',
        'id_butir_snp',
        'butir_pic_id',
        'tanggapan',
        'nomor_surat_direksi',
        'tanggal_surat_direksi',
        'perihal_memo',
        'batas_waktu',
        'deliverables',
        'dokumen',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'submitted_after_close_at' => 'datetime',
            'submitted_after_compilation_at' => 'datetime',
            'changed_after_compilation_at' => 'datetime',
            'tanggal_surat_direksi' => 'date',
            'batas_waktu' => 'date',
        ];
    }

    public function butir()
    {
        return $this->belongsTo(SnpButir::class, 'id_butir_snp', 'id_butir_snp');
    }

    public function review()
    {
        return $this->hasOne(SnpReview::class, 'id_tanggapan', 'id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    public function butirPic()
    {
        return $this->belongsTo(SnpButirPic::class, 'butir_pic_id', 'id');
    }

    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }
}
