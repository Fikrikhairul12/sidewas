<?php

namespace App\Services\Kunjungan;

use App\Enums\VisitStatus;
use App\Models\Kunjungan\Unit;
use App\Models\Kunjungan\Visit;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use UnexpectedValueException;

class MonevHistory
{
    public function import(array $archive): void
    {
        $archive = Validator::validate($archive, [
            'year' => ['required', 'integer', 'in:2026'],
            'members' => ['required', 'array', 'list'],
            'members.*' => ['array:id,name,role,committee'],
            'members.*.id' => ['required', 'string', 'distinct'],
            'members.*.name' => ['required', 'string'],
            'members.*.role' => ['required', 'string'],
            'members.*.committee' => ['present', 'nullable', 'string'],
            'offices' => ['required', 'array', 'list'],
            'offices.*' => ['array:id,name,type,region'],
            'offices.*.id' => ['required', 'string', 'distinct'],
            'offices.*.name' => ['required', 'string'],
            'offices.*.type' => ['required', 'in:kw,kc'],
            'offices.*.region' => ['required', 'string'],
            'trips' => ['required', 'array', 'list'],
            'trips.*' => ['array:id,date,endDate,dateLabel,scheduledDate,semester,memberIds,officeIds,reportComplete,reportId'],
            'trips.*.id' => ['required', 'regex:/^jadwal-[1-9][0-9]{0,5}$/', 'distinct'],
            'trips.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2026-01-01', 'before_or_equal:2026-12-31'],
            'trips.*.endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:trips.*.date'],
            'trips.*.dateLabel' => ['required', 'string'],
            'trips.*.scheduledDate' => ['required', 'date_format:Y-m-d'],
            'trips.*.semester' => ['required', 'in:1,2'],
            'trips.*.memberIds' => ['required', 'array', 'list'],
            'trips.*.memberIds.*' => ['required', 'string'],
            'trips.*.officeIds' => ['required', 'array', 'list'],
            'trips.*.officeIds.*' => ['required', 'string'],
            'trips.*.reportComplete' => ['required', 'boolean'],
            'trips.*.reportId' => ['present', 'nullable', 'string'],
            'reports' => ['present', 'array', 'list'],
            'reports.*' => ['array:id,agenda,memo,memoUrl,findings,recommendations'],
            'reports.*.id' => ['required', 'string', 'distinct'],
            'reports.*.agenda' => ['present', 'nullable', 'string'],
            'reports.*.memo' => ['present', 'nullable', 'string'],
            'reports.*.memoUrl' => ['present', 'nullable', 'url:https'],
            'reports.*.findings' => ['present', 'array', 'list'],
            'reports.*.findings.*' => ['required', 'string'],
            'reports.*.recommendations' => ['present', 'array', 'list'],
            'reports.*.recommendations.*' => ['required', 'string'],
        ]);

        $members = collect($archive['members'])->map(fn (array $member, int $index): array => [
            ...$member, 'position' => $index,
        ])->keyBy('id');
        $offices = collect($archive['offices'])->keyBy('id');
        $reports = collect($archive['reports'])->keyBy('id');
        $units = Unit::query()->get(['id', 'kode_unit', 'kode_wil', 'nama_unit_kerja'])
            ->groupBy(fn (Unit $unit): string => $this->officeKey(
                $unit->kode_unit === $unit->kode_wil ? 'kw' : 'kc', $unit->nama_unit_kerja,
            ));

        DB::connection('mysql_kunjungan')->transaction(function () use ($archive, $members, $offices, $reports, $units): void {
            foreach ($archive['trips'] as $trip) {
                $participants = collect($trip['memberIds'])->map(fn (string $id): ?array => $members->get($id));
                $destinations = collect($trip['officeIds'])->map(fn (string $id): ?array => $offices->get($id));
                $report = $trip['reportId'] === null ? null : $reports->get($trip['reportId']);

                if ($participants->containsStrict(null) || $destinations->containsStrict(null)
                    || ($trip['reportId'] !== null && $report === null)) {
                    throw new UnexpectedValueException('Data rujukan Monev tidak lengkap untuk '.$trip['id'].'.');
                }

                $number = sprintf('MONEV-%d-%03d', $archive['year'], (int) substr($trip['id'], 7));
                $visit = Visit::query()->firstOrNew(['visit_number' => $number]);

                if ($visit->exists) {
                    if ($visit->status !== VisitStatus::HISTORICAL_MONEV || ($visit->monev_history['id'] ?? null) !== $trip['id']) {
                        throw new UnexpectedValueException('Nomor kunjungan sudah terpakai: '.$number);
                    }

                    continue;
                }

                $unitIds = $destinations->map(function (array $office) use ($units): ?int {
                    $matches = $units->get($this->officeKey($office['type'], $office['name']));

                    return $matches?->count() === 1 ? $matches->first()->id : null;
                })->filter()->unique()->values();
                $purpose = ($report['agenda'] ?? null) ?: 'Perjalanan Dinas Monev ke '.$destinations->pluck('name')->implode(', ');

                $visit->fill([
                    'title' => Str::limit($purpose, 147),
                    'destination_unit_id' => $unitIds->first(),
                    'pic_unit_kerja_id' => null,
                    'start_at' => $trip['date'].' 00:00:00',
                    'end_at' => $trip['endDate'].' 23:59:59',
                    'purpose' => $purpose,
                    'status' => VisitStatus::HISTORICAL_MONEV,
                    'monev_history' => [
                        ...Arr::only($trip, ['id', 'dateLabel', 'scheduledDate']),
                        'semester' => (int) $trip['semester'],
                        'reportComplete' => (bool) $trip['reportComplete'],
                        'members' => $participants->values()->all(),
                        'offices' => $destinations->values()->all(),
                        'report' => $report,
                    ],
                ])->save();
                $visit->destinations()->attach($unitIds->all());
            }
        });
    }

    public function forYear(int $year): ?array
    {
        $visits = Visit::query()->where('status', VisitStatus::HISTORICAL_MONEV)
            ->where('start_at', '>=', sprintf('%d-01-01 00:00:00', $year))
            ->where('start_at', '<', sprintf('%d-01-01 00:00:00', $year + 1))
            ->latest('start_at')->orderBy('id')->get(['id', 'start_at', 'end_at', 'monev_history']);

        if ($visits->isEmpty()) {
            return null;
        }

        $history = $visits->pluck('monev_history');

        return [
            'year' => $year,
            'members' => $history->pluck('members')->collapse()->unique('id')->sortBy('position')
                ->map(fn (array $member): array => Arr::except($member, 'position'))->values()->all(),
            'offices' => $history->pluck('offices')->collapse()->unique('id')->values()->all(),
            'reports' => $history->pluck('report')->filter()->unique('id')->values()->all(),
            'trips' => $visits->map(function (Visit $visit): array {
                $trip = $visit->monev_history;

                return [
                    ...Arr::only($trip, ['id', 'dateLabel', 'scheduledDate', 'semester', 'reportComplete']),
                    'date' => $visit->start_at->toDateString(),
                    'endDate' => $visit->end_at->toDateString(),
                    'memberIds' => array_column($trip['members'], 'id'),
                    'officeIds' => array_column($trip['offices'], 'id'),
                    'reportId' => $trip['report']['id'] ?? null,
                    'url' => route('kunjungan.visits.show', $visit),
                ];
            })->all(),
        ];
    }

    private function officeKey(string $type, string $name): string
    {
        $name = preg_replace('/^Kantor (?:Wilayah|Cabang)\s+|\s*\([^)]*\)\s*$/iu', '', trim($name));

        return $type.':'.Str::lower(Str::squish($name));
    }
}
