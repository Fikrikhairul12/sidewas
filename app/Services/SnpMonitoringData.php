<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Enums\TahapProses;
use App\Models\Komite;
use App\Models\SnpArsip;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpReview;
use App\Models\SnpTanggapan;
use App\Models\SnpTindakLanjut;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SnpMonitoringData
{
    public const STATUSES = SnpDashboard::LABELS + ['belum' => 'Belum Ditanggapi', 'draft' => 'Draft'];

    public function __construct(
        private SnpDashboard $dashboard,
        private SnpPerekamanList $list,
        private SnpArchiveReport $archiveReport,
        private SnpButirContent $content,
    ) {}

    /** @return list<int> */
    public function years(): array
    {
        $dates = SnpRecord::query()->toBase()->whereNotNull('tanggal_surat')->distinct()->pluck('tanggal_surat');
        if ($this->list->arsipTersedia()) {
            $dates = $dates->concat(SnpArsip::query()->toBase()->whereNotNull('tanggal_surat')->distinct()->pluck('tanggal_surat'));
        }

        return $dates->map(fn (string $date): int => (int) substr($date, 0, 4))
            ->filter(fn (int $year): bool => $year >= 1000)
            ->unique()->sortDesc()->values()->all();
    }

    /**
     * @return Collection<int, array{number: string|null, subject: string, date: CarbonInterface|null, status: string, memo: string, documents: string, items: Collection}>
     */
    public function letters(?int $year): Collection
    {
        return (new SnpRecord)->getConnection()->transaction(function () use ($year): Collection {
            $usesStages = IsianUnitTahapService::enabled('snp');
            $perButir = SnpButirWorkflow::enabled();
            $records = $this->inYear(SnpRecord::query(), $year)
                ->with([
                    'putaran',
                    'butirSnp' => fn ($butirs) => $butirs->orderBy('id')->with([
                        'butirPics.unitKerja', 'butirPics.komite', 'tanggapanUnit.unitKerja',
                        'tanggapanUnit.butirPic.unitKerja', 'tindakLanjuts.unitKerja',
                        'tindakLanjuts.butirPic.unitKerja', 'kompilasis', 'reviews',
                    ])->when($perButir, fn ($query) => $query->with('tahapAktif')),
                ])
                ->when($usesStages && ! $perButir, fn ($query) => $query->with('tahapAktif'))
                ->get();
            $states = $records->isEmpty() ? collect() : $this->dashboard->snapshot(null, includeDetail: true, year: $year)['entries']
                ->pluck('items')->collapse()->keyBy('butir.id');
            $letters = $records->map(function (SnpRecord $record) use ($states, $usesStages, $perButir): array {
                return [
                    'number' => $record->nomor_surat,
                    'subject' => $record->perihal_surat ?? '',
                    'date' => $record->tanggal_surat,
                    'status' => $record->statusLabel(),
                    'memo' => $this->filename($record->dokumen_memo),
                    'documents' => $this->documentNames($record),
                    'items' => $record->butirSnp->map(fn (SnpButir $butir): array => $this->activeItem(
                        $record, $butir, $states->get($butir->id, []), $usesStages, $perButir
                    )),
                ];
            });

            if ($this->list->arsipTersedia()) {
                $letters = $letters->concat($this->archiveLetters($this->inYear(SnpArsip::query(), $year)->get()));
            }

            return $letters->sortBy([['date', 'desc'], ['number', 'asc']])->values();
        });
    }

    private function inYear(Builder $query, ?int $year): Builder
    {
        return $year === null ? $query : $query->whereYear('tanggal_surat', $year);
    }

    /** @param array<string, mixed> $state */
    private function activeItem(SnpRecord $record, SnpButir $butir, array $state, bool $usesStages, bool $perButir): array
    {
        $stage = $perButir ? $butir->tahapAktif : ($usesStages ? $record->tahapAktif : null);
        $deadline = $state['deadline'] ?? $record->jth_tempo;
        $responses = $butir->tanggapanUnit->filter(fn (SnpTanggapan $entry): bool => filled($this->content->plain($entry->tanggapan)));
        $followups = $butir->tindakLanjuts->filter(fn (SnpTindakLanjut $entry): bool => filled($this->content->plain($entry->tindak_lanjut)));
        $compilations = $butir->kompilasis->filter(fn ($entry): bool => filled($this->content->plain($entry->hasil_kompilasi)));
        $reviews = $butir->reviews->filter(fn (SnpReview $entry): bool => filled($entry->hasil_review)
            || filled($entry->status) && $entry->status !== ReviuStatus::BelumDitanggapi->value);
        $entries = $butir->tanggapanUnit->concat($butir->tindakLanjuts)->concat($butir->kompilasis)->concat($butir->reviews);
        $documents = $entries->map(fn (Model $entry): string => $this->documentNames($entry));

        $responseLines = $responses->map(fn (SnpTanggapan $entry): string => $this->inputText($entry, 'Tanggapan Awal', $entry->tanggapan))
            ->concat($followups->map(fn (SnpTindakLanjut $entry): string => $this->inputText(
                $entry, trim('Tindak Lanjut '.$entry->putaran_tl), $entry->tindak_lanjut
            )))
            ->concat($compilations->map(fn ($entry): string => $this->contentBlock(
                'Kompilasi '.($entry->tahap_kompilasi === 'tindak_lanjut' ? 'Tindak Lanjut '.$entry->putaran_tl : 'Tanggapan Awal'),
                $entry->hasil_kompilasi
            )));
        $reviewLines = $reviews->map(fn (SnpReview $entry): string => $this->contentBlock(
            implode(' ', array_filter([$entry->tanggal_reviu?->format('d/m/Y'), ReviuStatus::labelFor($entry->status)])),
            $entry->hasil_review
        ));
        $timeline = $responses->concat($followups)->pluck('created_at')->filter()
            ->map(fn (CarbonInterface $date): string => 'Isian tercatat '.$date->format('d/m/Y'));
        if ($stage?->mulai_at) {
            $timeline->prepend('Mulai '.$stage->mulai_at->format('d/m/Y'));
        }

        $pic = $butir->butirPics;
        $units = fn (string $type): string => $this->lines($pic->where('jenis_pic', $type)->map(
            fn ($row) => $row->unitKerja?->kode_unit ?: $row->unitKerja?->nama_unit
        ), ', ');
        $hasActivity = $responses->isNotEmpty() || $followups->isNotEmpty() || $compilations->isNotEmpty() || $reviews->isNotEmpty();
        $status = match (true) {
            $record->status === 'draft' || $butir->status === 'draft' => 'draft',
            ($state['state'] ?? null) === 'direksi' && ! $hasActivity && $stage?->tahap_proses !== TahapProses::TindakLanjut => 'belum',
            default => $state['state'] ?? ($hasActivity ? 'direksi' : 'belum'),
        };

        $references = $entries->map(fn (Model $entry): string => trim(implode(' ', array_filter([
            $entry->nomor_surat_direksi,
            $entry instanceof SnpTanggapan ? $entry->tanggal_surat_direksi?->format('d/m/Y') : null,
        ]))));
        $roundIds = $entries->pluck('putaran_id')->push($stage?->putaran_asal_id)->filter()->unique();
        $references = $references->concat($record->putaran->whereIn('id', $roundIds)->pluck('nomor_surat_direksi'));

        return [
            'id' => $butir->id_butir_snp,
            'short_id' => Str::afterLast($butir->id_butir_snp, '.'),
            'content' => $this->content->plain($butir->butir_snp),
            'committee' => $this->lines($pic->pluck('komite')->filter()->map(fn (Komite $komite) => $komite->kode_komite ?: $komite->nama_komite), ', '),
            'primary' => $units('utama'),
            'support' => $units('pendukung'),
            'responses' => $this->lines($responseLines, "\n\n"),
            'timeline' => $this->lines($timeline),
            'deliverables' => $this->lines($entries->map(fn (Model $entry): string => $this->content->plain($entry->deliverables)), "\n\n"),
            'documents' => $this->lines($documents),
            'reviews' => $this->lines($reviewLines, "\n\n"),
            'review_outcome' => $this->lines($reviews->map(fn (SnpReview $entry) => ReviuStatus::labelFor($entry->status))),
            'director_letters' => $this->lines($references),
            'deadline' => $deadline ? Carbon::parse($deadline) : null,
            'status' => $status,
        ];
    }

    /** @param Collection<int, SnpArsip> $archives */
    private function archiveLetters(Collection $archives): Collection
    {
        $rows = $this->archiveReport->rows($archives, null, [], false)->groupBy('record.id');
        $committees = $archives->isEmpty() ? collect() : Komite::query()->pluck('kode_komite', 'id');

        return $archives->map(function (SnpArsip $archive) use ($rows, $committees): array {
            $rounds = collect($archive->putaranPerButir())->groupBy('butir_key');
            $memo = $archive->berkas['dokumen-memo']['nama'] ?? '';

            return [
                'number' => $archive->nomor_surat,
                'subject' => $this->lines([$archive->perihal_surat, SnpArsip::TAG]),
                'date' => $archive->tanggal_surat,
                'status' => $this->lines([SnpButirWorkflow::statusLabel($archive->statusSuratArsip()), SnpArsip::TAG], ' / '),
                'memo' => $memo,
                'documents' => $this->lines([$archive->berkas['dokumen-surat']['nama'] ?? '', $memo]),
                'items' => $rows->get($archive->id, collect())->whereNotNull('butir')->values()->map(
                    fn (array $row, int $index): array => $this->archiveItem(
                        $row, $rounds->get($row['butir']['key'], collect()), $committees, $index + 1
                    )
                ),
            ];
        });
    }

    private function archiveItem(array $row, Collection $rounds, Collection $committees, int $number): array
    {
        $key = $row['butir']['key'];
        $rounds = $rounds->sortBy(fn ($round) => $round['nomor_putaran'] ?? PHP_INT_MAX);
        $last = $rounds->last();
        $history = $last['riwayat'][$key] ?? [];
        $content = fn (string $field): string => $this->lines(collect($row['sections'][$field] ?? [])
            ->map(fn (array $section): string => $this->contentBlock($section['label'] ?? '', $section['content'])), "\n\n");
        $status = match ($row['record']->keputusanButir($key, $rounds->all())) {
            'tindak_lanjut_sesuai', 'selesai_tuntas' => 'selesai',
            'tidak_dapat_ditindaklanjuti' => 'tidak_dapat',
            'tindak_lanjut_belum_sesuai' => 'direksi',
            'belum_ditanggapi' => 'reviu',
            default => match (true) {
                filled($history['kompilasi']['hasil_kompilasi'] ?? null) => 'reviu',
                collect($history['isian'] ?? [])->contains(fn (array $entry): bool => filled($entry['isi'] ?? null)) => 'kompilasi',
                (int) ($last['nomor_putaran'] ?? 0) > 0 => 'direksi',
                default => 'belum',
            },
        };

        return [
            'id' => $row['id'],
            'short_id' => (string) $number,
            'content' => $this->content->plain($row['butir']['butir_snp'] ?? null),
            'committee' => $committees->get($row['butir']['komite_id'] ?? '') ?: $content('komite'),
            'primary' => $content('pic_utama'),
            'support' => $content('pic_pendukung'),
            'responses' => $content('tanggapan_tl'),
            'timeline' => $this->lines($rounds->flatMap(fn (array $round): array => [
                ! empty($round['mulai']) ? 'Mulai '.Carbon::parse($round['mulai'])->format('d/m/Y') : '',
                ! empty($round['batas']) ? 'Batas '.Carbon::parse($round['batas'])->format('d/m/Y') : '',
            ])),
            'deliverables' => $content('deliverable'),
            'documents' => $this->lines(collect($row['sections']['dokumen'] ?? [])->pluck('content')),
            'reviews' => $content('hasil_reviu'),
            'review_outcome' => $this->lines($rounds->map(fn (array $round): ?string => isset($round['riwayat'][$key]['reviu']['status']) ? ReviuStatus::labelFor($round['riwayat'][$key]['reviu']['status']) : null)),
            'director_letters' => $this->lines($rounds->flatMap(fn (array $round): array => [
                $round['nomor_surat_direksi'] ?? null,
                ...array_column($round['riwayat'][$key]['isian'] ?? [], 'nomor_surat_direksi'),
            ])),
            'deadline' => ! empty($last['batas']) ? Carbon::parse($last['batas']) : null,
            'status' => $status,
        ];
    }

    private function inputText(SnpTanggapan|SnpTindakLanjut $entry, string $label, ?string $value): string
    {
        $unit = $entry->unitKerja ?? $entry->butirPic?->unitKerja;

        return $this->contentBlock(trim($label.' '.($unit?->kode_unit ?: $unit?->nama_unit)), $value);
    }

    private function contentBlock(string $heading, ?string $value): string
    {
        return $this->lines([$heading, $this->content->plain($value)]);
    }

    private function documentNames(Model $entry): string
    {
        return $this->lines([
            $this->filename($entry->getRawOriginal('dokumen')),
            $this->filename($entry->getRawOriginal('dokumen_memo')),
        ]);
    }

    private function filename(?string $path): string
    {
        return filled($path) ? basename(str_replace('\\', '/', $path)) : '';
    }

    private function lines(iterable $values, string $separator = "\n"): string
    {
        return collect($values)->map(fn ($value): string => trim((string) $value))
            ->filter(fn (string $value): bool => $value !== '')->unique()->implode($separator);
    }
}
