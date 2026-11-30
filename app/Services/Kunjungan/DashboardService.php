<?php

namespace App\Services\Kunjungan;

use App\Enums\VisitReportStatus;
use App\Enums\VisitStatus;
use App\Models\Kunjungan\Employee;
use App\Models\Kunjungan\Visit;
use App\Models\User;
use App\Services\Identity\CurrentEmployeeResolver;
use App\Services\Identity\SidewasEmployeeSynchronizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        private CurrentEmployeeResolver $employees,
        private SidewasEmployeeSynchronizer $directory,
    ) {}

    public function data(User $user): array
    {
        $employee = $this->employees->find($user);
        $base = $this->scopeFor($user, $employee)->where('status', '!=', VisitStatus::HISTORICAL_MONEV);
        $year = now()->toImmutable()->startOfYear();
        $trackedStatuses = [
            VisitStatus::PENDING->value, VisitStatus::REJECTED->value,
            VisitStatus::APPROVED->value, VisitStatus::ONGOING->value,
            VisitStatus::WAITING_REPORT->value, VisitStatus::COMPLETED->value,
        ];
        $stats = [
            'total' => (clone $base)->whereIn('status', $trackedStatuses)->count(),
            'month' => (clone $base)->whereIn('status', $trackedStatuses)->whereBetween('start_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            'pending' => (clone $base)->where('status', VisitStatus::PENDING->value)->count(),
            'ongoing' => (clone $base)->where('status', VisitStatus::ONGOING->value)->count(),
            'waiting_report' => (clone $base)->where('status', VisitStatus::WAITING_REPORT->value)->count(),
            'upcoming' => (clone $base)->where('status', VisitStatus::APPROVED->value)->where('start_at', '>', now())->count(),
            'completed' => (clone $base)->where('status', VisitStatus::COMPLETED->value)->count(),
        ];
        $upcoming = (clone $base)->with(['destinationUnit', 'destinations', 'picUnitKerja.direktorat'])->withCount('participants')
            ->where('status', VisitStatus::APPROVED->value)->where('start_at', '>', now())->orderBy('start_at')->first();
        $recent = (clone $base)->with(['destinationUnit', 'destinations', 'picUnitKerja.direktorat'])->withCount('participants')->latest('start_at')->limit(5)->get();
        $reportRequired = (clone $base)->whereIn('status', [
            VisitStatus::WAITING_REPORT->value,
            VisitStatus::COMPLETED->value,
        ])->count();
        $reportsApproved = (clone $base)->whereIn('status', [
            VisitStatus::WAITING_REPORT->value,
            VisitStatus::COMPLETED->value,
        ])->whereHas('currentReport', fn (Builder $query) => $query->where('status', VisitReportStatus::Approved->value))->count();
        $reportsMissing = (clone $base)->where('status', VisitStatus::WAITING_REPORT->value)
            ->whereDoesntHave('currentReport')->count();
        $reportsPending = (clone $base)->where('status', VisitStatus::WAITING_REPORT->value)
            ->whereHas('currentReport', fn (Builder $query) => $query->where('status', VisitReportStatus::Pending->value))->count();
        $reportsRejected = (clone $base)->where('status', VisitStatus::WAITING_REPORT->value)
            ->whereHas('currentReport', fn (Builder $query) => $query->where('status', VisitReportStatus::Rejected->value))->count();
        $outstandingReports = (clone $base)->with(['destinationUnit', 'destinations', 'currentReport'])
            ->where('status', VisitStatus::WAITING_REPORT->value)
            ->where(function (Builder $query): void {
                $query->whereDoesntHave('currentReport')
                    ->orWhereHas('currentReport', fn (Builder $report) => $report->where('status', VisitReportStatus::Rejected->value));
            })
            ->oldest('end_at')->limit(3)->get();
        $chartVisits = (clone $base)->whereIn('status', $trackedStatuses)
            ->whereBetween('start_at', [$year, $year->endOfYear()]);
        $chartData = $this->monthlyCounts($chartVisits);

        return [
            'stats' => $stats,
            'upcomingVisit' => $upcoming,
            'recentVisits' => $recent,
            'chartYear' => $year,
            'chartData' => $chartData,
            'monthlyVisits' => $this->monthlyVisits($chartVisits, $chartData, $year),
            'employee' => $employee,
            'reportHealth' => [
                'required' => $reportRequired,
                'approved' => $reportsApproved,
                'missing' => $reportsMissing,
                'pending' => $reportsPending,
                'rejected' => $reportsRejected,
                'actionable' => $reportsMissing + $reportsRejected,
                'percentage' => $reportRequired > 0 ? (int) round(($reportsApproved / $reportRequired) * 100) : 100,
            ],
            'outstandingReports' => $outstandingReports,
        ];
    }

    public function scopeFor(User $user, ?Employee $employee = null): Builder
    {
        $this->directory->syncAll();
        $query = Visit::query();

        if ($user->canViewAllVisits()) {
            return $query;
        }

        return $employee
            ? $query->where('status', '!=', VisitStatus::HISTORICAL_MONEV)->participatedBy($employee->id)
            : $query->whereRaw('1 = 0');
    }

    private function monthlyCounts(Builder $base): array
    {
        $driver = $base->getModel()->getConnection()->getDriverName();
        $monthSql = $driver === 'sqlite' ? "CAST(strftime('%m', start_at) AS INTEGER)" : 'MONTH(start_at)';
        $rows = (clone $base)
            ->selectRaw("{$monthSql} as month_number, count(*) as aggregate")
            ->groupByRaw($monthSql)->pluck('aggregate', 'month_number');

        return collect(range(1, 12))->map(fn ($month) => (int) ($rows[$month] ?? 0))->all();
    }

    /** @return Collection<int, Collection<int, Visit>> */
    private function monthlyVisits(Builder $base, array $counts, CarbonImmutable $year): Collection
    {
        $visits = new EloquentCollection;

        foreach ($counts as $index => $count) {
            if ($count === 0) {
                continue;
            }

            $month = $year->addMonths($index);
            $visits->push(...(clone $base)
                ->where('start_at', '>=', $month)
                ->where('start_at', '<', $month->addMonth())
                ->latest('start_at')->orderByDesc('id')->limit(5)->get());
        }

        return $visits->load(['destinationUnit', 'destinations', 'picUnitKerja.direktorat'])
            ->loadCount('participants')
            ->groupBy(fn (Visit $visit): int => $visit->start_at->month - 1);
    }
}
