<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Enums\SuratStatus;
use App\Enums\TahapProses;
use App\Models\Komite;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpTanggapan;
use App\Models\UnitKerja;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class SnpDashboard
{
    public const LABELS = [
        'selesai' => 'Selesai',
        'reviu' => 'Reviu Dewas',
        'kompilasi' => 'Kompilasi',
        'direksi' => 'TL Direksi',
        'tidak_dapat' => 'Tidak dapat ditindaklanjuti',
    ];

    public const IN_PROGRESS = ['reviu', 'kompilasi', 'direksi'];

    private const EMPTY_STATES = ['selesai' => 0, 'reviu' => 0, 'kompilasi' => 0, 'direksi' => 0, 'tidak_dapat' => 0];

    /** @return array{counts: array<string, int>, responded: int, pending: Collection, committees: list<array>, years: list<array>, areas: list<array>, picGroups: array, entries: Collection, committeeLabels: array<int, string>} */
    public function summary(?string $period): array
    {
        ['entries' => $entries, 'units' => $units, 'committeeLabels' => $committeeLabels] = $this->snapshot($period);
        $items = $entries->pluck('items')->collapse();
        $pending = $entries->where('responded', false)->pluck('record');

        return [
            'counts' => $this->counts($entries->count(), $items),
            'responded' => $entries->count() - $pending->count(),
            'pending' => $pending,
            'committees' => $items->groupBy('committee_ids')->sortKeys()->map(fn (Collection $rows, int $id): array => [
                'label' => $committeeLabels[$id],
                'counts' => $this->counts($rows->pluck('record_id')->unique()->count(), $rows),
            ])->values()->all(),
            'years' => $entries->groupBy('year')->sortKeys(SORT_NATURAL)->map(fn (Collection $letters, int|string $year): array => [
                'label' => (string) $year,
                'counts' => $this->counts($letters->count(), $letters->pluck('items')->collapse()),
            ])->values()->all(),
            'areas' => $this->areas($entries),
            'picGroups' => $this->picGroups($items, $units),
            'entries' => $entries,
            'committeeLabels' => $committeeLabels,
        ];
    }

    /** @return array{entries: Collection, units: Collection, committeeLabels: array<int, string>} */
    public function snapshot(?string $period, bool $includeDetail = false, ?int $year = null): array
    {
        $perButir = SnpButirWorkflow::enabled();
        $entries = $this->records($period, $includeDetail, $perButir, $year)->keyBy('id')->map(function (SnpRecord $record) use ($includeDetail, $perButir): array {
            $letterYear = $record->tanggal_surat?->year ?? 0;
            $legacyRound = $record->putaran->first()?->id;
            $initialStages = ($record->getRelations()['tahapanProses'] ?? collect())->pluck('id')->all();
            $legacyActive = $this->activeContext($record, $legacyRound);
            $items = $record->butirSnp->map(function (SnpButir $butir) use ($record, $legacyActive, $includeDetail, $perButir): array {
                $butir->setRelation('record', $record);
                $active = $perButir ? fn (Model $row): bool => $butir->tahap_aktif_id !== null && (int) $row->tahap_id === (int) $butir->tahap_aktif_id : $legacyActive;
                $deadline = $includeDetail && $perButir
                    ? app(SuratTanggalService::class)->deadline($butir->tahapAktif, $butir)
                    : (($record->getRelations()['tahapAktif'] ?? null)?->jatuh_tempo ?? $record->jth_tempo);

                return [
                    'record_id' => $record->id,
                    'butir' => $butir,
                    'state' => $this->state($record, $butir, $active, $perButir),
                    'deadline' => $deadline,
                    'deliverables' => $includeDetail
                        ? ($butir->reviews->first($active)?->deliverables ?: $butir->kompilasis->first($active)?->deliverables)
                        : null,
                    'committee_ids' => $butir->butirPics->pluck('komite_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all() ?: [0],
                    'unit_ids' => $butir->butirPics->pluck('unit_kerja_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all(),
                ];
            });

            return [
                'record' => $record,
                'year' => $letterYear > 0 ? (string) $letterYear : 'Tanpa tanggal',
                'area_id' => (int) ($record->cluster?->id ?? 0),
                'responded' => $record->butirSnp->contains(fn (SnpButir $butir): bool => $butir->tanggapanUnit->contains(
                    fn (SnpTanggapan $response): bool => $this->isInitialResponse($response, $initialStages, $legacyRound),
                )),
                'items' => $items,
                'counts' => $this->counts(1, $items),
                'committee_ids' => $items->pluck('committee_ids')->collapse()->unique()->values()->all(),
                'unit_ids' => $items->pluck('unit_ids')->collapse()->unique()->values()->all(),
            ];
        });

        $committeeIds = $entries->pluck('committee_ids')->collapse()->unique()->sort()->all();
        $committees = Komite::query()->whereKey($committeeIds)->get(['id', 'kode_komite', 'nama_komite'])->keyBy('id');
        $committeeLabels = collect($committeeIds)->mapWithKeys(fn (int $id): array => [
            $id => $committees->get($id)?->kode_komite ?: ($committees->get($id)?->nama_komite ?? 'Komite belum ditetapkan'),
        ])->all();
        $units = UnitKerja::query()->whereKey($entries->pluck('unit_ids')->collapse()->unique()->all())
            ->with('direktorat:id,nama_direktorat')->get(['id', 'direktorat_id', 'nama_unit', 'kode_unit'])->keyBy('id');

        return compact('entries', 'units', 'committeeLabels');
    }

    /** @return list<array> */
    private function areas(Collection $entries): array
    {
        return $entries->groupBy('area_id')->map(function (Collection $letters, int $id): array {
            return [
                'id' => $id,
                'label' => $letters->first()['record']->cluster?->nama_cluster ?? 'Area belum ditetapkan',
                'counts' => $this->counts($letters->count(), $letters->pluck('items')->collapse()),
                'by_committee' => $letters->groupBy('committee_ids')->map->count()->all(),
                'by_period' => $letters->countBy(fn (array $entry): string => isset(SnpRecord::PERIODE_DEWAS[$entry['record']->periode_dewas])
                    ? $entry['record']->periode_dewas
                    : 'belum')->all(),
                'letter_ids' => $letters->pluck('record.id')->all(),
            ];
        })->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** @return array{direktorat: list<array>, unit: list<array>} */
    private function picGroups(Collection $items, Collection $units): array
    {
        $openItems = $items->whereIn('state', self::IN_PROGRESS);
        $directorates = $units->pluck('direktorat')->filter()->keyBy('id');
        $forDirectorate = $openItems->groupBy(fn (array $item): array => $units->only($item['unit_ids'])
            ->pluck('direktorat_id')->filter()->unique()->all());

        $rows = fn (Collection $groups, callable $label): array => $groups->map(fn (Collection $group, int $id): array => [
            'id' => $id,
            'label' => $label($id),
            'total' => $group->count(),
            'letter_ids' => $group->pluck('record_id')->unique()->values()->all(),
        ])->filter(fn (array $row): bool => $row['label'] !== null)
            ->sortBy([['total', 'desc'], ['label', 'asc']])->values()->all();

        return [
            'direktorat' => $rows($forDirectorate, fn (int $id): ?string => $directorates->get($id)?->nama_direktorat),
            'unit' => $rows($openItems->groupBy('unit_ids'), fn (int $id): ?string => $units->get($id)?->nama_unit),
        ];
    }

    /** @return array<string, int> */
    private function counts(int $letters, Collection $items): array
    {
        return ['surat' => $letters, ...self::EMPTY_STATES, ...$items->countBy('state')->all()];
    }

    /** @return Collection<int, SnpRecord> */
    private function records(?string $period, bool $includeDetail, bool $perButir, ?int $year): Collection
    {
        $query = SnpRecord::query();
        $hasStages = $query->getModel()->getConnection()->getSchemaBuilder()->hasColumn('tb_record', 'tahap_aktif_id');
        $context = ['id', 'id_butir_snp', 'putaran_id', ...($hasStages ? ['tahap_id'] : [])];

        return $query
            ->select('id', 'id_snp', 'nomor_surat', 'perihal_surat', 'tanggal_surat', 'status', 'putaran_aktif_id', 'periode_dewas', 'cluster_id', 'sub_cluster_id')
            ->when($includeDetail, fn ($query) => $query->addSelect('jth_tempo')->with('subCluster:id,nama_sub_cluster'))
            ->where('status', '!=', SuratStatus::Draft->value)
            ->when($period !== null, fn ($query) => $query->where('periode_dewas', $period))
            ->when($year !== null, fn ($query) => $query->whereYear('tanggal_surat', $year))
            ->when($hasStages, fn ($query) => $query->addSelect('tahap_aktif_id')
                ->with(['tahapanProses' => fn ($stages) => $stages->select('id', 'record_id')->where('tahap_proses', TahapProses::TanggapanAwal->value)]))
            ->when($includeDetail && $hasStages, fn ($query) => $query->with('tahapAktif:id,jatuh_tempo'))
            ->with([
                'cluster:id,nama_cluster',
                'putaran' => fn ($rounds) => $rounds->select('id', 'record_id')->where('nomor_putaran', 0),
                'butirSnp' => fn ($butirs) => $butirs->select('id', 'id_snp', 'id_butir_snp', 'status')
                    ->when($perButir, fn ($query) => $query->addSelect('tahap_aktif_id', 'closed_review_id'))
                    ->when($perButir && $includeDetail, fn ($query) => $query->with('tahapAktif.riwayatTanggal'))
                    ->when($includeDetail, fn ($query) => $query->addSelect('butir_snp'))
                    ->where('status', '!=', SuratStatus::Draft->value)
                    ->with([
                        'butirPics' => fn ($pics) => $pics->select('id_butir_snp', 'komite_id', 'unit_kerja_id')->whereIn('jenis_pic', ['komite', 'utama', 'pendukung']),
                        'tanggapanUnit' => fn ($input) => $input->select($context)->whereRaw("TRIM(tanggapan) <> ''"),
                        'tindakLanjuts' => fn ($input) => $input->select([...$context, 'putaran_tl'])->whereRaw("TRIM(tindak_lanjut) <> ''"),
                        'kompilasis' => fn ($compilations) => $compilations->select([...$context, ...($includeDetail ? ['deliverables'] : [])])
                            ->where('status', 'dalam_proses_reviu_dewas')->orderByDesc('id'),
                        'reviews' => fn ($reviews) => $reviews->select([...$context, 'status', 'tahap_review', 'putaran_tl', ...($includeDetail ? ['deliverables'] : [])])
                            ->orderByDesc('id'),
                    ]),
            ])
            ->orderByDesc('tanggal_surat')
            ->orderByDesc('id')
            ->get();
    }

    private function isInitialResponse(SnpTanggapan $response, array $initialStages, ?int $legacyRound): bool
    {
        $stage = $response->getRawOriginal('tahap_id');

        return $stage !== null
            ? in_array((int) $stage, $initialStages, true)
            : $response->putaran_id === null || (int) $response->putaran_id === $legacyRound;
    }

    private function activeContext(SnpRecord $record, ?int $legacyRound): Closure
    {
        $stage = $record->getRawOriginal('tahap_aktif_id');
        $round = $record->putaran_aktif_id ?? $legacyRound;

        return static fn (Model $row): bool => $stage !== null
            ? (int) $row->getRawOriginal('tahap_id') === (int) $stage
            : $row->getRawOriginal('tahap_id') === null
                && ((int) $row->putaran_id === (int) $round || ($record->putaran_aktif_id === null && $row->putaran_id === null));
    }

    private function state(SnpRecord $record, SnpButir $butir, Closure $active, bool $perButir): string
    {
        $review = $butir->reviews->first($active);
        $decision = $perButir
            ? ($butir->closed_review_id !== null ? $butir->reviews->firstWhere('id', $butir->closed_review_id)?->status : $review?->status)
            : ($record->statusSurat()?->isClosed() ? $record->status : $review?->status);
        if ($decision === ReviuStatus::TidakDapatDitindaklanjuti->value || ! $perButir && $butir->status === ReviuStatus::TidakDapatDitindaklanjuti->value) {
            return 'tidak_dapat';
        }
        if (in_array($decision, [ReviuStatus::TindakLanjutSesuai->value, 'selesai_tuntas'], true)
            || ! $perButir && ($butir->status === 'selesai_tuntas' || $record->status === 'tuntas')) {
            return 'selesai';
        }
        if (in_array($decision, [ReviuStatus::TindakLanjutBelumSesuai->value, 'dalam_proses_tindak_lanjut_direksi'], true)) {
            $nextRound = $review->tahap_review === 'tindak_lanjut' ? (int) $review->putaran_tl + 1 : 1;
            $hasFollowUp = $butir->tindakLanjuts->contains(fn (Model $input): bool => $active($input) && $input->putaran_tl >= $nextRound);

            return $hasFollowUp ? 'kompilasi' : 'direksi';
        }

        return match (true) {
            in_array($decision, [ReviuStatus::BelumDitanggapi->value, 'dalam_proses_reviu_dewas'], true),
            $butir->kompilasis->contains($active) => 'reviu',
            $butir->tanggapanUnit->contains($active), $butir->tindakLanjuts->contains($active) => 'kompilasi',
            default => 'direksi',
        };
    }
}
