<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Models\Komite;
use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Models\UnitKerja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SnpArchiveReport
{
    public static function recordId(SnpArsip $archive): string
    {
        return 'arsip:'.$archive->id;
    }

    public static function displayId(SnpArsip $archive): string
    {
        return filled($archive->nomor_surat) ? SnpRecord::generateIdSnp($archive->nomor_surat) : 'Arsip tanpa nomor';
    }

    /** @param Collection<int, SnpArsip> $archives */
    public function choices(Collection $archives): array
    {
        $units = $this->units($archives);

        return $archives->mapWithKeys(function (SnpArsip $archive) use ($units): array {
            $rounds = collect($archive->putaranPerButir())->groupBy('butir_key');
            $choices = collect($archive->butir ?? [])->values()->map(function (array $butir, int $index) use ($archive, $rounds, $units): array {
                $unitOptions = $rounds->get($butir['key'], collect())->flatMap(fn (array $round): array => $round['riwayat'][$butir['key']]['isian'] ?? [])
                    ->map(fn (array $entry): array => [
                        'id' => (int) ($entry['unit_kerja_id'] ?? 0),
                        'label' => $this->unitLabel($entry['unit_kerja_id'] ?? null, $units),
                    ])->unique('id')->values();

                return [
                    'id' => $this->butirId($archive, $butir),
                    'id_butir_snp' => 'Butir '.($index + 1),
                    'butir_snp' => $butir['butir_snp'] ?? null,
                    'tanggapan_units' => $unitOptions,
                    'tindak_lanjut_units' => $unitOptions,
                ];
            });

            return [$archive->id => $choices];
        })->all();
    }

    /**
     * @param  Collection<int, SnpArsip>  $archives
     * @param  Collection<int, string>|null  $selectedButirs
     * @param  array<string, mixed>  $selection
     */
    public function rows(Collection $archives, ?Collection $selectedButirs, array $selection, bool $letterOnly): Collection
    {
        $units = $letterOnly ? collect() : $this->units($archives);
        $committees = $letterOnly || $archives->isEmpty() ? collect() : Komite::query()->pluck('nama_komite', 'id');

        return $archives->flatMap(function (SnpArsip $archive) use ($selectedButirs, $selection, $letterOnly, $units, $committees): Collection {
            $items = collect($archive->butir ?? [])->values();
            $rounds = $letterOnly ? collect() : collect($archive->putaranPerButir());
            if ($letterOnly || $items->isEmpty()) {
                $items = collect([null]);
            } elseif ($selectedButirs !== null) {
                $items = $items->filter(fn (array $butir): bool => $selectedButirs->containsStrict($this->butirId($archive, $butir)));
            }
            $firstIndex = $items->keys()->first();

            return $items->map(fn (?array $butir, int $index): array => [
                'record' => $archive,
                'id' => self::displayId($archive).($butir ? ' / Butir '.($index + 1) : ''),
                'butir' => $butir,
                'first' => $index === $firstIndex,
                'archive' => true,
                'sections' => $letterOnly ? [] : $this->sections($archive, $butir, $rounds, $units, $committees, $selection),
            ])->values();
        });
    }

    private function butirId(SnpArsip $archive, array $butir): string
    {
        return self::recordId($archive).':'.$butir['key'];
    }

    /** @param Collection<int, SnpArsip> $archives */
    private function units(Collection $archives): Collection
    {
        $unitIds = $archives->flatMap(fn (SnpArsip $archive): array => [
            ...data_get($archive->butir ?? [], '*.unit_kerja_utama_id', []),
            ...data_get($archive->butir ?? [], '*.unit_kerja_pendukung_id.*', []),
            ...data_get($archive->putaran ?? [], '*.riwayat.*.isian.*.unit_kerja_id', []),
        ])->filter()->unique()->values()->all();

        return UnitKerja::query()->whereKey($unitIds)->get(['id', 'kode_unit', 'nama_unit'])
            ->mapWithKeys(fn (UnitKerja $unit): array => [$unit->id => implode(' - ', array_filter([$unit->kode_unit, $unit->nama_unit]))]);
    }

    private function unitLabel(int|string|null $id, Collection $units): string
    {
        return $id ? $units->get($id, 'Unit #'.$id) : 'Unit tidak tercatat (data lama)';
    }

    private function sections(SnpArsip $archive, ?array $butir, Collection $rounds, Collection $units, Collection $committees, array $selection): array
    {
        $sections = [];
        foreach (['dokumen-surat', 'dokumen-memo'] as $slot) {
            $this->addDocument($sections, $archive, $slot);
        }
        if (! $butir) {
            $this->addSection($sections, 'status', null, SnpButirWorkflow::statusLabel($archive->statusSuratArsip()));

            return $sections;
        }

        $key = $butir['key'];
        $primary = filled($butir['unit_kerja_utama_id'] ?? null) ? $this->unitLabel($butir['unit_kerja_utama_id'], $units) : null;
        $support = collect($butir['unit_kerja_pendukung_id'] ?? [])->filter()->map(fn ($id): string => $this->unitLabel($id, $units))->implode(', ');
        $this->addSection($sections, 'pic_utama', null, $primary);
        $this->addSection($sections, 'pic_pendukung', null, $support);
        $this->addSection($sections, 'pic_unit', 'Utama', $primary);
        $this->addSection($sections, 'pic_unit', 'Pendukung', $support);
        $this->addSection($sections, 'komite', null, $committees->get($butir['komite_id'] ?? ''));
        $decision = $archive->keputusanButir($key, $rounds->all());
        $this->addSection($sections, 'status', null, $decision === null ? 'Dalam proses' : ReviuStatus::labelFor($decision));

        foreach ($rounds->where('butir_key', $key)->sortBy(fn (array $round): int => (int) ($round['nomor_putaran'] ?? PHP_INT_MAX)) as $round) {
            $number = $round['nomor_putaran'] ?? null;
            $initial = in_array($number, [0, '0'], true);
            $label = $initial ? 'Tanggapan Awal' : trim('Tindak Lanjut '.$number);
            $history = $round['riwayat'][$key] ?? [];
            $prefix = $round['key'].'-'.$key;
            $unitFilter = $initial ? 'tanggapan_unit_kerja_ids' : 'tindak_lanjut_unit_kerja_ids';
            $unitIds = array_map('intval', $selection[$unitFilter] ?? []);

            $this->addSection($sections, 'jatuh_tempo', $label, filled($round['batas'] ?? null) ? Carbon::parse($round['batas'])->format('d/m/Y') : null);
            foreach ($history['isian'] ?? [] as $entry) {
                $unitId = $entry['unit_kerja_id'] ?? null;
                if ($unitIds !== [] && ! in_array((int) $unitId, $unitIds, true)) {
                    continue;
                }
                $entryLabel = $label.' · '.$this->unitLabel($unitId, $units);
                $this->addSection($sections, $initial ? 'tanggapan_unit' : 'tindak_lanjut_unit', $entryLabel, $entry['isi'] ?? null);
                $this->addSection($sections, 'tanggapan_tl', $entryLabel, $entry['isi'] ?? null);
                $this->addSection($sections, 'deliverable', $entryLabel, $entry['deliverables'] ?? null);
                $this->addDocument($sections, $archive, $prefix.'-isian-'.$entry['key'], $entryLabel);
            }

            $compilation = $history['kompilasi'] ?? [];
            $review = $history['reviu'] ?? [];
            $compilationLabel = 'Kompilasi '.$label;
            $reviewLabel = 'Reviu '.$label;
            $this->addSection($sections, $initial ? 'kompilasi_tanggapan' : 'kompilasi_tindak_lanjut', $compilationLabel, $compilation['hasil_kompilasi'] ?? null);
            $this->addSection($sections, 'tanggapan_tl', $compilationLabel, $compilation['hasil_kompilasi'] ?? null);
            $this->addSection($sections, 'deliverable', $compilationLabel, $compilation['deliverables'] ?? null);
            $this->addSection($sections, 'hasil_reviu', $reviewLabel, $review['hasil_review'] ?? null);
            $this->addSection($sections, 'deliverable', $reviewLabel, $review['deliverables'] ?? null);
            $this->addDocument($sections, $archive, $prefix.'-kompilasi', $compilationLabel);
            $this->addDocument($sections, $archive, $prefix.'-reviu', $reviewLabel);
            $this->addDocument($sections, $archive, $prefix.'-memo-reviu', 'Memo '.$reviewLabel);
        }

        return $sections;
    }

    private function addSection(array &$sections, string $field, ?string $label, ?string $content): void
    {
        if (filled($content)) {
            $sections[$field][] = ['label' => $label, 'content' => $content];
        }
    }

    private function addDocument(array &$sections, SnpArsip $archive, string $slot, ?string $label = null): void
    {
        $document = $archive->berkas[$slot] ?? null;
        if ($document) {
            $sections['dokumen'][] = [
                'label' => $label,
                'content' => $document['nama'],
                'url' => route('snp.arsip.dokumen', ['arsip' => $archive->uuid, 'slot' => $slot]),
            ];
        }
    }
}
