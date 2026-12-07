<?php

namespace App\Models;

use App\Enums\ReviuStatus;
use App\Models\Concerns\BelongsToSuratPutaran;
use App\Models\Concerns\HasKeputusanReviu;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SnpReview extends Model
{
    use BelongsToSuratPutaran;
    use HasKeputusanReviu;
    use TracksUser;

    public const CLOSING_STATUSES = [
        ReviuStatus::TindakLanjutSesuai->value,
        ReviuStatus::TidakDapatDitindaklanjuti->value,
    ];

    protected $connection = 'mysql_snp';

    protected $table = 'tb_review';

    protected $fillable = [
        'putaran_id',
        'kompilasi_id',
        'id_butir_snp',
        'putaran_tl',
        'id_tanggapan',
        'id_tindak_lanjut',
        'tahap_review',
        'komite_id',
        'hasil_review',
        'nomor_surat_direksi',
        'deliverables',
        'dokumen',
        'dokumen_memo',
        'status',
        'tanggal_reviu',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return ['tanggal_reviu' => 'date'];
    }

    public function butir()
    {
        return $this->belongsTo(SnpButir::class, 'id_butir_snp', 'id_butir_snp');
    }

    public function kompilasiPutaran(): BelongsTo
    {
        return $this->belongsTo(SnpKompilasi::class, 'kompilasi_id');
    }

    public function tanggapan()
    {
        return $this->belongsTo(SnpTanggapan::class, 'id_tanggapan', 'id');
    }

    public function tindakLanjut()
    {
        return $this->belongsTo(SnpTindakLanjut::class, 'id_tindak_lanjut', 'id');
    }

    public function kompilasiTanggapan()
    {
        return $this->hasOne(SnpKompilasi::class, 'id_butir_snp', 'id_butir_snp')
            ->where('tahap_kompilasi', 'tanggapan');
    }

    public function kompilasiTindakLanjut()
    {
        return $this->hasOne(SnpKompilasi::class, 'id_butir_snp', 'id_butir_snp')
            ->where('tahap_kompilasi', 'tindak_lanjut')
            ->latestOfMany('id');
    }

    public function komite()
    {
        return $this->belongsTo(Komite::class, 'komite_id', 'id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }
}
