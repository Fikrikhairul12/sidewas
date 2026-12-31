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

    public const LETTER_FIELDS = ['nomor_surat_reviu', 'tanggal_surat_reviu', 'perihal_surat'];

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
        ...self::LETTER_FIELDS,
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
        return ['tanggal_reviu' => 'date', 'tanggal_surat_reviu' => 'date'];
    }

    public function butir()
    {
        return $this->belongsTo(SnpButir::class, 'id_butir_snp', 'id_butir_snp');
    }

    public function kompilasiPutaran(): BelongsTo
    {
        return $this->belongsTo(SnpKompilasi::class, 'kompilasi_id');
    }

    public function nomorSuratDireksiDariKompilasi(): ?string
    {
        if ($this->kompilasi_id === null || ! in_array($this->tahap_review, ['tanggapan', 'tindak_lanjut'], true)) {
            return null;
        }

        $compilation = $this->kompilasiPutaran;

        return $compilation !== null
            && $compilation->id_butir_snp === $this->id_butir_snp
            && $compilation->tahap_kompilasi === $this->tahap_review
            && (int) $compilation->putaran_id === (int) $this->putaran_id
            && (int) $compilation->tahap_id === (int) $this->tahap_id
            && filled($compilation->nomor_surat_direksi) ? $compilation->nomor_surat_direksi : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function withCompilationLetterNumber(array $data): array
    {
        $number = $this->nomorSuratDireksiDariKompilasi();
        if ($number !== null) {
            $data['nomor_surat_direksi'] = $number;
        }

        return $data;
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
