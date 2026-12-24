<?php

namespace App\Services;

use App\Models\SnpArsip;
use App\Models\SnpRecord;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class SnpLetterNumber
{
    public function conflict(?string $number, ?SnpArsip $archive = null): ?string
    {
        $number = trim($number ?? '');
        $existingNumber = trim($archive?->nomor_surat ?? '');
        if ($number === '' || mb_strtolower($number) === mb_strtolower($existingNumber)) {
            return null;
        }

        $inPerekaman = SnpRecord::query()->useWritePdo()
            ->where(fn (Builder $records) => $records
                ->whereRaw('LOWER(TRIM(nomor_surat)) = LOWER(?)', [$number])
                ->orWhereRaw('LOWER(id_snp) = LOWER(?)', [SnpRecord::generateIdSnp($number)]))
            ->exists();

        if ($inPerekaman) {
            return 'Nomor surat sudah digunakan di Perekaman SNP.';
        }
        if (app(SnpPermanentDeletion::class)->hasPendingRequestsForNumber($number)) {
            return 'Pengajuan untuk surat lama dengan nomor ini sedang dibersihkan. Coba simpan lagi setelah proses selesai.';
        }

        $archives = SnpArsip::query()->useWritePdo();
        if (! $archives->getConnection()->getSchemaBuilder()->hasTable($archives->getModel()->getTable())) {
            return null;
        }

        $inArchive = $archives
            ->whereRaw('LOWER(TRIM(nomor_surat)) = LOWER(?)', [$number])
            ->when($archive !== null, fn (Builder $query) => $query->whereKeyNot($archive->getKey()))
            ->exists();

        return $inArchive ? 'Nomor surat sudah digunakan di Arsip SNP.' : null;
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    public function save(
        ?string $number,
        Closure $write,
        ?SnpArsip $archive = null,
        string $field = 'nomor_surat',
        int $conflictStatus = 422,
        int $attempts = 1,
    ): mixed {
        $connection = (new SnpRecord)->getConnection();
        // The same lock covers both tables and stays held until the write commits.
        $lock = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            ? hash('sha256', 'sidewas:snp:nomor-surat:'.$connection->getDatabaseName())
            : null;
        $locked = false;

        try {
            return $connection->transaction(function () use ($connection, $lock, &$locked, $number, $archive, $field, $conflictStatus, $write): mixed {
                if ($lock !== null && ! $locked) {
                    $locked = (int) $connection->selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false)->acquired === 1;
                    if (! $locked) {
                        throw ValidationException::withMessages([$field => 'Penyimpanan surat SNP sedang sibuk. Coba simpan lagi.']);
                    }
                }

                $conflict = $this->conflict($number, $archive);
                if ($conflict !== null) {
                    throw ValidationException::withMessages([$field => $conflict])->status($conflictStatus);
                }

                return $write();
            }, $attempts);
        } finally {
            if ($locked) {
                $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock], false);
            }
        }
    }
}
