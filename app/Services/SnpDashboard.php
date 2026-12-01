<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Enums\SuratStatus;
use App\Enums\TahapProses;
use App\Models\Komite;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpTanggapan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class SnpDashboard
{
    private const EMPTY_STATES = ['selesai' => 0, 'reviu' => 0, 'kompilasi' => 0, 'direksi' => 0, 'tidak_dapat' => 0];

    /** @return array{counts: array<string, int>, responded: int, pending: Collection, committees: list<array>, years: list<array>} */
    public function summary(?string $period): array
    {
        $records = $this->records($period);
        $pending = collect();
        $years = [];
        $committees = [];
        $counts = $this->totals();

        foreach ($records as $record) {
            $letterYear = $record->tanggal_surat?->year ?? 0;
            $year = $letterYear > 0 ? $letterYear : 'Tanpa tanggal';
            $legacyRound = $record->putaran->first()?->id;
            $initialStage = ($record->getRelations()['tahapanProses'] ?? null)?->first()?->id;
            $counts['surat']++;
            $years[$year] ??= $this->totals();
            $years[$year]['surat']++;
            $responded = false;
            $recordCommittees = [];

            foreach ($record->butirSnp as $butir) {
                $responded = $responded || $butir->tanggapanUnit->contains(
                    fn (SnpTanggapan $response): bool => $this->isInitialResponse($response, $initialStage, $legacyRound),
                );
                $state = $this->state($record, $butir, $legacyRound);
                $counts[$state]++;
                $years[$year][$state]++;

                $committeeIds = $butir->butirPics->pluck('komite_id')->filter()->unique();
                foreach ($committeeIds->isEmpty() ? [0] : $committeeIds as $committeeId) {
                    $committees[$committeeId] ??= $this->totals();
                    $committees[$committeeId][$state]++;
                    $recordCommittees[$committeeId] = true;
                }
            }

            foreach (array_keys($recordCommittees) as $committeeId) {
                $committees[$committeeId]['surat']++;
            }
            if (! $responded) {
                $pending->push($record);
            }
        }

        $committeeNames = Komite::query()->whereKey(array_keys($committees))
            ->get(['id', 'kode_komite', 'nama_komite'])->keyBy('id');
        ksort($years, SORT_NATURAL);
        ksort($committees);

        return [
            'counts' => $counts,
            'responded' => $counts['surat'] - $pending->count(),
            'pending' => $pending,
            'committees' => collect($committees)->map(function (array $counts, int $id) use ($committeeNames): array {
                $committee = $committeeNames->get($id);

                return ['label' => $committee?->kode_komite ?: ($committee?->nama_komite ?? 'Komite belum ditentukan'), 'counts' => $counts];
            })->values()->all(),
            'years' => collect($years)->map(fn (array $counts, int|string $year): array => ['label' => (string) $year, 'counts' => $counts])->values()->all(),
        ];
    }

    /** @return array<string, int> */
    private function totals(): array
    {
        return ['surat' => 0, ...self::EMPTY_STATES];
    }

    /** @return Collection<int, SnpRecord> */
    private function records(?string $period): Collection
    {
        $query = SnpRecord::query();
        $hasStages = $query->getModel()->getConnection()->getSchemaBuilder()->hasColumn('tb_record', 'tahap_aktif_id');
        $context = ['id', 'id_butir_snp', 'putaran_id', ...($hasStages ? ['tahap_id'] : [])];

        return $query
            ->select('id', 'id_snp', 'nomor_surat', 'perihal_surat', 'tanggal_surat', 'status', 'putaran_aktif_id')
            ->where('status', '!=', SuratStatus::Draft->value)
            ->when($period !== null, fn ($query) => $query->where('periode_dewas', $period))
            ->when($hasStages, fn ($query) => $query->addSelect('tahap_aktif_id')
                ->with(['tahapanProses' => fn ($stages) => $stages->select('id', 'record_id')->where('tahap_proses', TahapProses::TanggapanAwal->value)]))
            ->with([
                'putaran' => fn ($rounds) => $rounds->select('id', 'record_id')->where('nomor_putaran', 0),
                'butirSnp' => fn ($butirs) => $butirs->select('id', 'id_snp', 'id_butir_snp', 'status')
                    ->where('status', '!=', SuratStatus::Draft->value)
                    ->with([
                        'butirPics' => fn ($pics) => $pics->select('id_butir_snp', 'komite_id')->where('jenis_pic', 'komite'),
                        'tanggapanUnit' => fn ($input) => $input->select($context)->whereRaw("TRIM(tanggapan) <> ''"),
                        'tindakLanjuts' => fn ($input) => $input->select([...$context, 'putaran_tl'])->whereRaw("TRIM(tindak_lanjut) <> ''"),
                        'kompilasis' => fn ($compilations) => $compilations->select($context)->where('status', 'dalam_proses_reviu_dewas'),
                        'reviews' => fn ($reviews) => $reviews->select([...$context, 'status', 'tahap_review', 'putaran_tl'])->orderByDesc('id'),
                    ]),
            ])
            ->orderByDesc('tanggal_surat')
            ->orderByDesc('id')
            ->get();
    }

    private function isInitialResponse(SnpTanggapan $response, ?int $initialStage, ?int $legacyRound): bool
    {
        $stage = $response->getRawOriginal('tahap_id');

        return $stage !== null
            ? (int) $stage === $initialStage
            : $response->putaran_id === null || (int) $response->putaran_id === $legacyRound;
    }

    private function state(SnpRecord $record, SnpButir $butir, ?int $legacyRound): string
    {
        $stage = $record->getRawOriginal('tahap_aktif_id');
        $round = $record->putaran_aktif_id ?? $legacyRound;
        $active = static fn (Model $row): bool => $stage !== null
            ? (int) $row->getRawOriginal('tahap_id') === (int) $stage
            : $row->getRawOriginal('tahap_id') === null
                && ((int) $row->putaran_id === (int) $round || ($record->putaran_aktif_id === null && $row->putaran_id === null));

        $review = $butir->reviews->first($active);
        $decision = $record->statusSurat()?->isClosed() ? $record->status : $review?->status;
        if ($decision === ReviuStatus::TidakDapatDitindaklanjuti->value || $butir->status === ReviuStatus::TidakDapatDitindaklanjuti->value) {
            return 'tidak_dapat';
        }
        if (in_array($decision, [ReviuStatus::TindakLanjutSesuai->value, 'selesai_tuntas'], true)
            || $butir->status === 'selesai_tuntas' || $record->status === 'tuntas') {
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
