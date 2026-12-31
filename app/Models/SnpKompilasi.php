<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSuratPutaran;
use App\Models\Concerns\HasKompilasiSalinan;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

class SnpKompilasi extends Model
{
    use BelongsToSuratPutaran;
    use HasKompilasiSalinan;
    use TracksUser;

    public const LETTER_FIELDS = ['nomor_surat_direksi', 'tanggal_surat', 'perihal_surat'];

    protected $connection = 'mysql_snp';

    protected $table = 'tb_kompilasi';

    protected $fillable = [
        'putaran_id',
        'id_butir_snp',
        'putaran_tl',
        'tahap_kompilasi',
        'hasil_kompilasi',
        ...self::LETTER_FIELDS,
        'deliverables',
        'dokumen',
        'ubah_tgl',
        'status_pengajuan_tgl',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'ubah_tgl' => 'date',
        'tanggal_surat' => 'date',
    ];

    public function butir()
    {
        return $this->belongsTo(SnpButir::class, 'id_butir_snp', 'id_butir_snp');
    }

    public function canEditLetter(User $user): bool
    {
        return $user->isSuperAdmin()
            && in_array($this->tahap_kompilasi, ['tanggapan', 'tindak_lanjut'], true)
            && $this->status === 'dalam_proses_reviu_dewas';
    }

    public function letterVersion(): string
    {
        return hash('sha256', json_encode(Arr::only($this->getRawOriginal(), self::LETTER_FIELDS), JSON_THROW_ON_ERROR));
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(SnpReview::class, 'kompilasi_id');
    }

    public function bahan(): HasMany
    {
        return $this->hasMany(KompilasiBahan::class, 'kompilasi_id');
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
