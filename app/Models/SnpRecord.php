<?php

namespace App\Models;

use App\Models\Concerns\HasSuratPutaran;
use App\Models\Concerns\SyncsSuratAwalStatus;
use App\Models\Concerns\TracksUser;
use App\Services\IsianUnitTahapService;
use App\Services\SnpButirWorkflow;
use App\Services\SuratAwalStatusService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SnpRecord extends Model
{
    use HasSuratPutaran;
    use SyncsSuratAwalStatus;
    use TracksUser;

    public const PERIODE_DEWAS = [
        '2016-2021' => '2016 - 2021',
        '2021-2026' => '2021 - 2026',
        '2026-2031' => '2026 - 2031',
    ];

    protected $connection = 'mysql_snp';

    protected $table = 'tb_record';

    protected $fillable = [
        'id_snp',
        'cluster_id',
        'sub_cluster_id',
        'nomor_surat',
        'tanggal_surat',
        'periode_dewas',
        'perihal_surat',
        'dokumen',
        'dokumen_memo',
        'jth_tempo',
        'tenggat_tanggapan_awal',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
        'pernah_terbit' => 'boolean',
        'tanggal_surat' => 'date',
        'jth_tempo' => 'date',
        'tenggat_tanggapan_awal' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function ($record) {
            if (empty($record->id_snp)) {
                $record->id_snp = static::generateIdSnp($record->nomor_surat);
            }

            if (! IsianUnitTahapService::enabled('snp') && ! empty($record->tanggal_surat) && empty($record->jth_tempo)) {
                $record->jth_tempo = static::hitungJatuhTempo($record->tanggal_surat);
            }

            if (empty($record->status)) {
                $record->status = 'draft';
            }
        });
    }

    public static function generateIdSnp(string $nomorSurat): string
    {
        $nomorSurat = trim($nomorSurat);

        return $nomorSurat.'-SNP';
    }

    public static function hitungJatuhTempo(string|Carbon $tanggalMulai, int $jumlahHariKerja = 14): Carbon
    {
        $tanggal = Carbon::parse($tanggalMulai)->copy();
        $hariKerjaTerhitung = 0;

        while ($hariKerjaTerhitung < $jumlahHariKerja) {
            $tanggal->addDay();

            if ($tanggal->isWeekend()) {
                continue;
            }

            $hariKerjaTerhitung++;
        }

        return $tanggal;
    }

    public function cluster()
    {
        return $this->belongsTo(SnpCluster::class, 'cluster_id', 'id');
    }

    public function subCluster()
    {
        return $this->belongsTo(SnpSubCluster::class, 'sub_cluster_id', 'id');
    }

    public function butirSnp()
    {
        return $this->hasMany(SnpButir::class, 'id_snp', 'id_snp');
    }

    public function isEveryButirSelesaiTuntas(): bool
    {
        $this->loadMissing('butirSnp');

        if ($this->butirSnp->isEmpty()) {
            return false;
        }

        return $this->butirSnp->every(function (SnpButir $butir): bool {
            return $butir->statusTindakLanjut() === 'selesai_tuntas';
        });
    }

    public function isButirAdditionLocked(): bool
    {
        if (SnpButirWorkflow::enabled()) {
            return $this->isWorkflowClosed();
        }
        $this->loadMissing('butirSnp');

        if ($this->butirSnp->count() !== 1) {
            return false;
        }

        return $this->butirSnp->first()?->statusTindakLanjut() === 'selesai_tuntas';
    }

    public function syncStatusFromButir(?int $updatedBy = null): void
    {
        $service = new SuratAwalStatusService;
        if (SnpButirWorkflow::enabled()) {
            $service->synchronizeRecord($this);

            return;
        }
        if ($service->enabled($this->getConnectionName())) {
            if (! $this->usesPutaranWorkflow() && $updatedBy !== null
                && in_array($this->status, $service->initialValues(), true) && $this->isEveryButirSelesaiTuntas()) {
                $this->update(['status' => 'tuntas', 'updated_by' => $updatedBy]);
            } else {
                $service->synchronizeRecord($this);
            }

            return;
        }

        if ($this->usesPutaranWorkflow()) {
            return;
        }

        $this->loadMissing('butirSnp');

        $status = match (true) {
            $this->butirSnp->isEmpty() => 'draft',
            $this->isEveryButirSelesaiTuntas() => 'tuntas',
            default => 'dalam_proses',
        };

        $attributes = ['status' => $status];

        if ($updatedBy !== null) {
            $attributes['updated_by'] = $updatedBy;
        }

        $this->update($attributes);
    }

    public function statusLabel(): string
    {
        return SnpButirWorkflow::statusLabel($this->status);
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
