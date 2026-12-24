<?php

namespace App\Services;

use App\Models\DeleteRequest;
use App\Models\LogActivity;
use App\Models\SnpRecord;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SnpPermanentDeletion
{
    private const DELETIONS = 'tb_snp_penghapusan_permanen';

    private const BUTIR_TABLES = ['tb_butir_pic', 'tb_tanggapan', 'tb_tindak_lanjut', 'tb_kompilasi', 'tb_review'];

    private const DELETE_ORDER = [
        'tb_surat_tanggal_riwayat', 'tb_surat_rekonsiliasi', 'tb_kompilasi_bahan', 'tb_isian_unit_tahap',
        'tb_review', 'tb_kompilasi', 'tb_tindak_lanjut', 'tb_tanggapan', 'tb_butir_pic',
        'tb_butir_snp', 'tb_surat_tahap', 'tb_surat_putaran', 'tb_record',
    ];

    private const REFERENCES = [
        'tb_record' => [
            'putaran_aktif_id' => 'tb_surat_putaran', 'tahap_aktif_id' => 'tb_surat_tahap',
            'closed_putaran_id' => 'tb_surat_putaran', 'closed_review_id' => 'tb_review',
        ],
        'tb_butir_snp' => ['tahap_aktif_id' => 'tb_surat_tahap', 'closed_review_id' => 'tb_review'],
        'tb_surat_tahap' => ['putaran_asal_id' => 'tb_surat_putaran', 'butir_snp_id' => 'tb_butir_snp'],
        'tb_tanggapan' => ['butir_pic_id' => 'tb_butir_pic', 'putaran_id' => 'tb_surat_putaran', 'tahap_id' => 'tb_surat_tahap'],
        'tb_tindak_lanjut' => ['butir_pic_id' => 'tb_butir_pic', 'putaran_id' => 'tb_surat_putaran', 'tahap_id' => 'tb_surat_tahap'],
        'tb_kompilasi' => ['putaran_id' => 'tb_surat_putaran', 'tahap_id' => 'tb_surat_tahap'],
        'tb_review' => [
            'kompilasi_id' => 'tb_kompilasi', 'id_tanggapan' => 'tb_tanggapan', 'id_tindak_lanjut' => 'tb_tindak_lanjut',
            'putaran_id' => 'tb_surat_putaran', 'tahap_id' => 'tb_surat_tahap',
        ],
        'tb_kompilasi_bahan' => ['kompilasi_id' => 'tb_kompilasi', 'tahap_id' => 'tb_surat_tahap'],
        'tb_isian_unit_tahap' => ['tahap_id' => 'tb_surat_tahap'],
        'tb_surat_tanggal_riwayat' => ['tahap_id' => 'tb_surat_tahap', 'kompilasi_id' => 'tb_kompilasi', 'review_id' => 'tb_review'],
        'tb_surat_rekonsiliasi' => ['tahap_id' => 'tb_surat_tahap'],
    ];

    public function __construct(private SnpDeletionFiles $files) {}

    public static function confirmationFor(SnpRecord $record): string
    {
        $number = trim($record->nomor_surat ?? '');

        return $number === '' ? $record->id_snp : $number;
    }

    public function delete(SnpRecord $record, User $actor, Request $request, string $confirmation, string $reason): bool
    {
        $db = $record->getConnection();
        $completed = false;

        $db->transaction(function () use ($db, $record, $actor, $request, $confirmation, $reason, &$completed): void {
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            if (trim($confirmation) !== self::confirmationFor($record)) {
                throw ValidationException::withMessages(['konfirmasi_nomor_surat' => 'Konfirmasi harus sama dengan nomor surat atau ID SNP yang ditampilkan.']);
            }

            $rows = $this->ownedRows($db, $record);
            $ids = array_map(fn (Collection $table): array => $table->pluck('id')->all(), $rows);
            $this->assertNoExternalReferences($db, $ids);
            $requests = DeleteRequest::query()->useWritePdo()
                ->where('type_code', 'snp')->where('table_name', 'tb_record')
                ->where('record_key', $record->id_snp)->get();

            $deletionId = $db->table(self::DELETIONS)->insertGetId([
                'record_id' => $record->id,
                'id_snp' => $record->id_snp,
                'nomor_surat' => $record->nomor_surat,
                'user_id' => $actor->id,
                'alasan' => $reason,
                'rincian' => json_encode([
                    'jumlah_butir' => count($ids['tb_butir_snp']),
                    'jumlah_kompilasi' => count($ids['tb_kompilasi']),
                    'jumlah_reviu' => count($ids['tb_review']),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ], JSON_THROW_ON_ERROR),
                'pekerjaan' => json_encode([
                    'lampiran' => $this->files->collect($rows, $requests, $record->id),
                    'pengajuan' => $requests->modelKeys(),
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            $pointers = array_intersect(array_keys(self::REFERENCES['tb_record']), array_keys($record->getAttributes()));
            if ($pointers !== []) {
                $db->table('tb_record')->where('id', $record->id)->update(array_fill_keys($pointers, null));
            }
            foreach (self::DELETE_ORDER as $table) {
                if (($ids[$table] ?? []) !== []) {
                    $db->table($table)->whereIn('id', $ids[$table])->delete();
                }
            }

            $db->afterCommit(function () use ($deletionId, &$completed): void {
                $completed = $this->complete($deletionId);
            });
        }, 3);

        return $completed;
    }

    /**
     * @return array<string, Collection<int, object>>
     */
    private function ownedRows(Connection $db, SnpRecord $record): array
    {
        $rows = [
            'tb_record' => collect([(object) $record->getAttributes()]),
            'tb_butir_snp' => $db->table('tb_butir_snp')->where('id_snp', $record->id_snp)->lockForUpdate()->get(),
        ];
        $butirKeys = $rows['tb_butir_snp']->pluck('id_butir_snp');
        foreach (self::BUTIR_TABLES as $table) {
            $rows[$table] = $db->table($table)->whereIn('id_butir_snp', $butirKeys)->lockForUpdate()->get();
        }

        $schema = $db->getSchemaBuilder();
        if ($schema->hasTable('tb_surat_putaran')) {
            $rows['tb_surat_putaran'] = $db->table('tb_surat_putaran')->where('record_id', $record->id)->lockForUpdate()->get();
        }
        if ($schema->hasTable('tb_surat_tahap')) {
            $rows['tb_surat_tahap'] = $db->table('tb_surat_tahap')->where('record_id', $record->id)
                ->orWhere(fn (Builder $query) => $query->whereNull('record_id')
                    ->whereIn('putaran_asal_id', $rows['tb_surat_putaran']->pluck('id')))
                ->lockForUpdate()->get();
        }
        if ($schema->hasTable('tb_kompilasi_bahan')) {
            $rows['tb_kompilasi_bahan'] = $db->table('tb_kompilasi_bahan')
                ->whereIn('kompilasi_id', $rows['tb_kompilasi']->pluck('id'))->lockForUpdate()->get();
        }

        $stageIds = ($rows['tb_surat_tahap'] ?? collect())->pluck('id');
        if ($schema->hasTable('tb_isian_unit_tahap')) {
            $rows['tb_isian_unit_tahap'] = $db->table('tb_isian_unit_tahap')->whereIn('tahap_id', $stageIds)
                ->whereNotExists(fn (Builder $query) => $query->from('tb_butir_snp')
                    ->whereColumn('tb_butir_snp.id_butir_snp', 'tb_isian_unit_tahap.butir_key')
                    ->where('tb_butir_snp.id_snp', '!=', $record->id_snp))
                ->lockForUpdate()->get();
        }
        if ($schema->hasTable('tb_surat_tanggal_riwayat')) {
            $rows['tb_surat_tanggal_riwayat'] = $db->table('tb_surat_tanggal_riwayat')->where('record_id', $record->id)
                ->orWhere(fn (Builder $query) => $query->whereNull('record_id')->whereIn('tahap_id', $stageIds))
                ->lockForUpdate()->get();
        }
        if ($schema->hasTable('tb_surat_rekonsiliasi')) {
            $rows['tb_surat_rekonsiliasi'] = $db->table('tb_surat_rekonsiliasi')->where('record_id', $record->id)
                ->orWhere(fn (Builder $query) => $query->whereNull('record_id')->where(function (Builder $query) use ($rows, $stageIds): void {
                    $query->whereIn('tahap_id', $stageIds);
                    foreach ($rows as $table => $source) {
                        if ($source->isNotEmpty()) {
                            $query->orWhere(fn (Builder $item) => $item->where('tabel_sumber', $table)->whereIn('sumber_id', $source->pluck('id')));
                        }
                    }
                }))->lockForUpdate()->get();
        }

        return $rows;
    }

    /** @param array<string, list<int>> $ids */
    private function assertNoExternalReferences(Connection $db, array $ids): void
    {
        $schema = $db->getSchemaBuilder();

        foreach (array_intersect_key(self::REFERENCES, $ids) as $table => $references) {
            $columns = $schema->getColumnListing($table);
            foreach ($references as $column => $target) {
                if (($ids[$target] ?? []) === [] || ! in_array($column, $columns, true)) {
                    continue;
                }
                if ($db->table($table)->whereIn($column, $ids[$target])->whereNotIn('id', $ids[$table])->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['konfirmasi_nomor_surat' => 'Ada rujukan alur kerja lintas surat. Periksa relasi surat ini sebelum menghapusnya.']);
                }
            }
        }
    }

    public function hasPendingRequestsForNumber(string $number): bool
    {
        $db = DB::connection('mysql_snp');

        return $db->getSchemaBuilder()->hasTable(self::DELETIONS)
            && $db->table(self::DELETIONS)->useWritePdo()->whereNull('selesai_at')
                ->whereJsonLength('pekerjaan->pengajuan', '>', 0)
                ->where(fn (Builder $query) => $query->whereRaw('LOWER(TRIM(nomor_surat)) = LOWER(?)', [$number])
                    ->orWhereRaw('LOWER(id_snp) = LOWER(?)', [SnpRecord::generateIdSnp($number)]))
                ->exists();
    }

    public function retryPending(): int
    {
        $db = DB::connection('mysql_snp');
        if (! $db->getSchemaBuilder()->hasTable(self::DELETIONS)) {
            return 0;
        }

        $failed = 0;
        foreach ($db->table(self::DELETIONS)->useWritePdo()->select('id')->whereNull('selesai_at')->lazyById(50) as $deletion) {
            if (! $this->complete($deletion->id)) {
                $failed++;
            }
        }

        return $failed;
    }

    private function complete(int $deletionId): bool
    {
        $db = DB::connection('mysql_snp');

        try {
            return $db->transaction(function () use ($db, $deletionId): bool {
                $entry = $db->table(self::DELETIONS)->where('id', $deletionId);
                $deletion = (clone $entry)->whereNull('selesai_at')->lockForUpdate()->first();
                if ($deletion === null) {
                    return true;
                }

                $work = json_decode($deletion->pekerjaan, true, flags: JSON_THROW_ON_ERROR);
                $this->recordActivity($deletion, $work['pengajuan']);
                try {
                    $this->files->deleteUnreferenced($db, $work['lampiran'], $deletion->record_id);
                } catch (Throwable $exception) {
                    $work['pengajuan'] = [];
                    $entry->update(['pekerjaan' => json_encode($work, JSON_THROW_ON_ERROR)]);
                    report($exception);

                    return false;
                }

                $entry->update(['pekerjaan' => null, 'selesai_at' => now()]);

                return true;
            });
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /** @param list<int> $requestIds */
    private function recordActivity(object $deletion, array $requestIds): void
    {
        DB::connection('mysql')->transaction(function () use ($deletion, $requestIds): void {
            $details = json_decode($deletion->rincian, true, flags: JSON_THROW_ON_ERROR);
            if (! LogActivity::query()->where('type_code', 'snp')->where('action', 'delete_permanent')
                ->where('record_key', $deletion->id_snp)->where('new_values->penghapusan_id', $deletion->id)->exists()) {
                LogActivity::create([
                    'user_id' => User::query()->whereKey($deletion->user_id)->value('id'),
                    'type_code' => 'snp',
                    'database_name' => 'sidewas_snp',
                    'table_name' => 'tb_record',
                    'record_key' => $deletion->id_snp,
                    'action' => 'delete_permanent',
                    'description' => 'Super Admin menghapus permanen surat SNP.',
                    'new_values' => [
                        'penghapusan_id' => $deletion->id,
                        'surat_id' => $deletion->record_id,
                        'nomor_surat' => $deletion->nomor_surat,
                        'alasan' => $deletion->alasan,
                        'dihapus_at' => $deletion->created_at,
                        'jumlah_butir' => $details['jumlah_butir'],
                        'jumlah_kompilasi' => $details['jumlah_kompilasi'],
                        'jumlah_reviu' => $details['jumlah_reviu'],
                    ],
                    'ip_address' => $details['ip_address'],
                    'user_agent' => $details['user_agent'],
                ]);
            }

            DeleteRequest::query()->where('type_code', 'snp')->where('table_name', 'tb_record')
                ->where('record_key', $deletion->id_snp)->whereKey($requestIds)->delete();
        });
    }
}
