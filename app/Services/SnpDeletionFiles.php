<?php

namespace App\Services;

use App\Models\DeleteRequest;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SnpDeletionFiles
{
    private const DOCUMENT_FIELDS = [
        'tb_record' => ['dokumen', 'dokumen_memo'],
        'tb_tanggapan' => ['dokumen'],
        'tb_tindak_lanjut' => ['dokumen'],
        'tb_kompilasi' => ['dokumen'],
        'tb_review' => ['dokumen', 'dokumen_memo'],
    ];

    /**
     * @param  array<string, Collection<int, object>>  $rows
     * @param  Collection<int, DeleteRequest>  $requests
     * @return list<array{disk: string, path: string}>
     */
    public function collect(array $rows, Collection $requests, int $recordId): array
    {
        $files = [];
        foreach (self::DOCUMENT_FIELDS as $table => $fields) {
            foreach ($rows[$table] as $row) {
                foreach ($fields as $field) {
                    $this->add($files, 'public', $row->{$field} ?? null, $recordId);
                }
            }
        }

        foreach ($rows['tb_kompilasi'] as $compilation) {
            $this->snapshotFiles($files, $compilation->salinan_konteks ?? null, $recordId, context: true);
        }
        foreach ($rows['tb_kompilasi_bahan'] ?? [] as $material) {
            $this->snapshotFiles($files, $material->salinan, $recordId);
        }
        foreach ($requests as $request) {
            foreach ($this->pendingUploads($request) as $path) {
                $this->add($files, 'public', $path, $recordId);
            }
        }
        foreach (Storage::disk('local')->allFiles('snp-images/'.$recordId) as $path) {
            $this->add($files, 'local', $path, $recordId);
        }

        return array_values($files);
    }

    /** @param list<array{disk: string, path: string}> $files */
    public function deleteUnreferenced(Connection $db, array $files, int $recordId): void
    {
        $referenced = $this->referencedFiles($db, $files, $recordId);

        foreach ($files as $file) {
            if (isset($referenced[$file['disk'].':'.$file['path']])) {
                continue;
            }

            $disk = Storage::disk($file['disk']);
            if ($disk->exists($file['path']) && ! $disk->delete($file['path'])) {
                throw new RuntimeException('Lampiran Surat SNP gagal dihapus.');
            }
        }
    }

    private function referencedFiles(Connection $db, array $files, int $recordId): array
    {
        $referenced = [];
        $publicPaths = array_column(array_filter($files, fn (array $file): bool => $file['disk'] === 'public'), 'path');

        if ($publicPaths !== []) {
            $schema = $db->getSchemaBuilder();
            foreach (self::DOCUMENT_FIELDS as $table => $fields) {
                $fields = array_intersect($fields, $schema->getColumnListing($table));
                foreach ($fields as $field) {
                    foreach ($db->table($table)->useWritePdo()->whereIn($field, $publicPaths)->distinct()->pluck($field) as $path) {
                        $referenced['public:'.$path] = true;
                    }
                }
            }
            foreach (DeleteRequest::query()->useWritePdo()->where('type_code', 'snp')->where('table_name', 'tb_record')->lazyById() as $request) {
                foreach ($this->pendingUploads($request) as $path) {
                    $referenced['public:'.$path] = true;
                }
            }
        }

        $copies = array_filter($files, fn (array $file): bool => $file['disk'] === 'local'
            && str_starts_with($file['path'], 'dokumen/salinan-kompilasi/'));
        if ($copies !== []) {
            $schema = $db->getSchemaBuilder();
            foreach (['tb_kompilasi' => 'salinan_konteks', 'tb_kompilasi_bahan' => 'salinan'] as $table => $field) {
                if (! $schema->hasColumn($table, $field)) {
                    continue;
                }
                foreach ($db->table($table)->useWritePdo()->select('id', $field)->whereNotNull($field)->lazyById() as $snapshot) {
                    $this->snapshotFiles($referenced, $snapshot->{$field}, $recordId, context: $table === 'tb_kompilasi');
                }
            }
        }

        return $referenced;
    }

    private function snapshotFiles(array &$files, ?string $encoded, int $recordId, bool $context = false): void
    {
        $snapshot = json_decode($encoded ?? '', true);
        $sections = $context ? [$snapshot['surat'] ?? [], $snapshot['butir'] ?? [], $snapshot['kompilasi'] ?? []] : [$snapshot];

        foreach ($sections as $section) {
            foreach ([$section['dokumen'] ?? null, $section['dokumen_memo'] ?? null] as $document) {
                $this->add($files, 'local', $document['path'] ?? null, $recordId);
                $this->add($files, 'public', $document['source_path'] ?? null, $recordId);
            }
            foreach ((array) ($section['gambar'] ?? []) as $image) {
                $this->add($files, 'local', $image['path'] ?? null, $recordId);
            }
        }
    }

    /** @return list<string> */
    private function pendingUploads(DeleteRequest $request): array
    {
        $edit = json_decode($request->reason ?? '', true);

        if (($edit['action'] ?? null) !== 'update_snp_perekaman') {
            return [];
        }

        return array_values(array_filter(
            array_column((array) data_get($edit, 'payload.files', []), 'path'),
            fn ($path): bool => is_string($path) && str_starts_with($path, 'dokumen/pending-edit-snp/')
        ));
    }

    private function add(array &$files, string $disk, mixed $path, int $recordId): void
    {
        if (! is_string($path) || $path === '' || str_starts_with($path, '/')
            || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0")
            || in_array('..', explode('/', $path), true) || in_array('.', explode('/', $path), true)) {
            return;
        }

        if ($disk === 'local' && ! str_starts_with($path, 'dokumen/salinan-kompilasi/')
            && ! str_starts_with($path, 'snp-images/'.$recordId.'/')) {
            return;
        }

        $files[$disk.':'.$path] = ['disk' => $disk, 'path' => $path];
    }
}
