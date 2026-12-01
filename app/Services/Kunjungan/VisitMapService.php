<?php

namespace App\Services\Kunjungan;

use App\Enums\VisitStatus;
use App\Models\Kunjungan\Employee;
use App\Models\Kunjungan\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VisitMapService
{
    /**
     * @return Collection<int, array{id: int, name: string, city: ?string, province: ?string, region_code: ?string, lat: float, lng: float, total: int, year: int, upcoming_count: int, last: ?string, next: ?string, history_url: string}>
     */
    public function markers(User $user, ?Employee $employee, bool $visitedOnly = false): Collection
    {
        $canViewAllVisits = $user->canViewAllVisits();
        $applyScope = function (Builder $query) use ($canViewAllVisits, $employee): void {
            if ($canViewAllVisits) {
                return;
            }

            if ($employee) {
                $query->where('visits.status', '!=', VisitStatus::HISTORICAL_MONEV)->participatedBy($employee->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        };
        $upcomingVisits = function (Builder $query) use ($applyScope): void {
            $applyScope($query);
            $query->where('status', VisitStatus::APPROVED->value)->where('start_at', '>', now());
        };

        return Unit::query()->whereNotNull('latitude')->whereNotNull('longitude')
            ->when($visitedOnly, fn (Builder $query) => $query->whereHas('destinationVisits', $applyScope))
            ->withCount([
                'destinationVisits as total_visits' => $applyScope,
                'destinationVisits as year_visits' => function (Builder $query) use ($applyScope): void {
                    $applyScope($query);
                    $query->whereBetween('start_at', [now()->startOfYear(), now()->endOfYear()]);
                },
                'destinationVisits as upcoming_visits' => $upcomingVisits,
            ])
            ->withMax(['destinationVisits as last_visit_at' => function (Builder $query) use ($applyScope): void {
                $applyScope($query);
                $query->where('start_at', '<=', now());
            }], 'start_at')
            ->withMin(['destinationVisits as next_visit_at' => $upcomingVisits], 'start_at')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'name' => $unit->nama_unit_kerja,
                'city' => $unit->kab_kota,
                'province' => $unit->provinsi,
                'region_code' => $unit->kode_wil,
                'lat' => $unit->latitude,
                'lng' => $unit->longitude,
                'total' => (int) $unit->total_visits,
                'year' => (int) $unit->year_visits,
                'upcoming_count' => (int) $unit->upcoming_visits,
                'last' => $unit->last_visit_at ? date('d-m-Y', strtotime($unit->last_visit_at)) : null,
                'next' => $unit->next_visit_at ? date('d-m-Y', strtotime($unit->next_visit_at)) : null,
                'history_url' => route('kunjungan.visits.index', ['unit_id' => $unit->id]),
            ]);
    }
}
