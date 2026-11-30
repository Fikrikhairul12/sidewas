<?php

namespace App\View;

use App\Enums\VisitReportStatus;
use App\Enums\VisitStatus;
use App\Models\Kunjungan\Employee;
use App\Models\Kunjungan\Unit;
use App\Models\Kunjungan\Visit;
use App\Models\Kunjungan\VisitApproval;
use App\Models\Kunjungan\VisitReport;
use App\Models\Kunjungan\VisitStatusLog;
use App\Models\UnitKerja;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class KunjunganWorkspaceData
{
    public function shell(User $user): array
    {
        $links = [
            ['Dashboard', 'kunjungan.dashboard', ['kunjungan.dashboard'], true],
            ['Daftar', 'kunjungan.visits.index', ['kunjungan.visits.index', 'kunjungan.visits.show', 'kunjungan.visits.edit'], true],
            ['Ajukan', 'kunjungan.visits.create', ['kunjungan.visits.create'], $user->canCreateKunjungan()],
            ['Kalender', 'kunjungan.calendar', ['kunjungan.calendar'], true],
            ['Peta', 'kunjungan.map', ['kunjungan.map'], true],
            ['Persetujuan', 'kunjungan.approvals.index', ['kunjungan.approvals.*'], $user->canModerateKunjungan()],
        ];
        $avatar = $user->avatar;
        if ($avatar && ! preg_match('/^(https?:)?\/\//', $avatar)) {
            $avatar = asset(str_starts_with($avatar, 'storage/') ? $avatar : 'storage/'.ltrim($avatar, '/'));
        }

        return [
            'navigation' => collect($links)
                ->filter(fn (array $link): bool => $link[3])
                ->map(fn (array $link): array => [
                    'label' => $link[0],
                    'url' => route($link[1]),
                    'active' => request()->routeIs(...$link[2]),
                ])->values()->all(),
            'account' => [
                'name' => $user->name,
                'initial' => Str::upper(Str::substr($user->name ?: 'S', 0, 1)),
                'avatar' => $avatar,
                'profileUrl' => route('profile.edit'),
                'logoutUrl' => route('logout'),
            ],
            'year' => now()->year,
            'locale' => str_replace('_', '-', app()->getLocale()),
            'dashboardUrl' => route('kunjungan.dashboard'),
            'createUrl' => $this->actionUrl(
                request()->routeIs('kunjungan.dashboard', 'kunjungan.visits.index') && Gate::allows('create', Visit::class),
                'kunjungan.visits.create',
            ),
            'listUrl' => route('kunjungan.visits.index'),
            'calendarUrl' => route('kunjungan.calendar'),
            'mapUrl' => route('kunjungan.map'),
        ];
    }

    public function dashboard(
        User $user,
        array $stats,
        CarbonImmutable $chartYear,
        array $chartData,
        Collection $monthlyVisits,
        array $reportHealth,
        Collection $outstandingReports,
        ?Visit $upcomingVisit,
        Collection $recentVisits,
        Collection $markers,
    ): array {
        $months = collect($chartData)->map(function (int $count, int $index) use ($chartYear, $monthlyVisits): array {
            $month = $chartYear->addMonths($index);

            return [
                'label' => $month->translatedFormat('M'),
                'longLabel' => $month->translatedFormat('F Y'),
                'count' => $count,
                'url' => route('kunjungan.visits.index', [
                    'date_from' => $month->toDateString(),
                    'date_to' => $month->endOfMonth()->toDateString(),
                ]),
                'visits' => $monthlyVisits->get($index, collect())->map(fn (Visit $visit): array => $this->visit($visit))->all(),
            ];
        })->values()->all();

        return [
            'canViewAll' => $user->canViewAllVisits(),
            'canModerate' => $user->canModerateKunjungan(),
            'stats' => $stats,
            'chartYear' => $chartYear->year,
            'months' => $months,
            'monthLabel' => now()->translatedFormat('M Y'),
            'monthUrl' => route('kunjungan.visits.index', [
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->endOfMonth()->toDateString(),
            ]),
            'statusUrls' => collect(VisitStatus::cases())->mapWithKeys(fn (VisitStatus $status): array => [
                $status->value => route('kunjungan.visits.index', ['status' => $status->value]),
            ])->all(),
            'reportHealth' => $reportHealth,
            'reportTasks' => $outstandingReports->map(fn (Visit $visit): array => [
                'id' => $visit->id,
                'title' => $visit->title,
                'url' => route('kunjungan.visits.show', $visit),
                'action' => Gate::allows('uploadReport', $visit)
                    ? ($visit->currentReport ? 'Perbaiki laporan' : 'Unggah laporan')
                    : 'Lihat detail',
            ])->all(),
            'upcoming' => $upcomingVisit ? $this->visit($upcomingVisit) : null,
            'recent' => $recentVisits->map(fn (Visit $visit): array => $this->visit($visit))->all(),
            'markers' => $markers->values()->all(),
        ];
    }

    public function listing(
        LengthAwarePaginator $visits,
        array $statuses,
        Collection $units,
        Collection $provinces,
        Collection $employees,
        Collection $picUnitKerjas,
    ): array {
        return [
            'rows' => $visits->getCollection()->map(function (Visit $visit): array {
                $report = $visit->currentReport;

                return [
                    ...$this->visit($visit),
                    'excerpt' => Str::limit($visit->purpose, 64),
                    'editUrl' => $this->actionUrl(Gate::allows('update', $visit), 'kunjungan.visits.edit', [$visit]),
                    'report' => $report ? ['version' => $report->version, 'status' => $this->status($report->status)] : null,
                ];
            })->all(),
            'pagination' => $this->pagination($visits),
            'values' => $this->queryValues(['search', 'status', 'province', 'unit_id', 'pic_unit_kerja_id', 'employee_id', 'date_from', 'date_to']),
            'statuses' => array_map(fn (VisitStatus $status): array => $this->option($status->value, $status->label()), $statuses),
            'provinces' => $provinces->map(fn (string $province): array => $this->option($province, $province))->all(),
            'units' => $units->map(fn (Unit $unit): array => $this->option($unit->id, $unit->nama_unit_kerja))->all(),
            'employees' => $employees->map(fn (Employee $employee): array => $this->option($employee->id, $employee->name))->all(),
            'picUnits' => $picUnitKerjas->map(fn (UnitKerja $unit): array => $this->option($unit->id, $this->picLabel($unit)))->all(),
        ];
    }

    public function form(
        Collection $units,
        Collection $employees,
        Collection $picUnitKerjas,
        Employee $currentEmployee,
        ?Visit $visit = null,
    ): array {
        $destinationIds = $visit?->destination_list->pluck('id')->all() ?? [];
        $participantIds = $visit?->participants->modelKeys() ?? [$currentEmployee->id];
        $rejection = $visit?->status === VisitStatus::REJECTED ? $visit->approvals()->latest('round')->first()?->notes : null;

        return [
            'editing' => $visit !== null,
            'number' => $visit?->visit_number,
            'action' => $visit ? route('kunjungan.visits.update', $visit) : route('kunjungan.visits.store'),
            'backUrl' => $visit ? route('kunjungan.visits.show', $visit) : route('kunjungan.visits.index'),
            'rejection' => $rejection,
            'values' => [
                'title' => old('title', $visit?->title),
                'letter_number' => old('letter_number', $visit?->letter_number),
                'start_at' => substr((string) old('start_at', $visit?->start_at?->toDateString()), 0, 10),
                'end_at' => substr((string) old('end_at', $visit?->end_at?->toDateString()), 0, 10),
                'purpose' => old('purpose', $visit?->purpose),
                'pic_unit_kerja_id' => old('pic_unit_kerja_id', $visit?->pic_unit_kerja_id),
                'destination_unit_ids' => $this->selectedIds(old('destination_unit_ids', $destinationIds)),
                'participant_ids' => $this->selectedIds(old('participant_ids', $participantIds)),
            ],
            'units' => $units->map(fn (Unit $unit): array => [
                ...$this->option($unit->id, $unit->kode_unit.' · '.$unit->nama_unit_kerja),
                'description' => $this->place($unit) ?: 'Wilayah belum tersedia',
            ])->all(),
            'employees' => $employees->map(fn (Employee $employee): array => [
                ...$this->option($employee->id, $employee->name),
                'description' => $this->employeeContext($employee),
            ])->all(),
            'picGroups' => $picUnitKerjas
                ->groupBy(fn (UnitKerja $unit): string => $unit->direktorat?->nama_direktorat ?: 'Tanpa Direktorat')
                ->map(fn (Collection $items, string $name): array => [
                    'name' => $name,
                    'options' => $items->map(fn (UnitKerja $unit): array => $this->option($unit->id, $this->picLabel($unit)))->values()->all(),
                ])->values()->all(),
        ];
    }

    public function detail(Visit $visit, Collection $actorNames): array
    {
        $canEdit = Gate::allows('update', $visit);
        $canApprove = Gate::allows('approve', $visit);
        $currentReport = $visit->reports->firstWhere('is_current', true);
        $history = $visit->monev_history;
        $dates = [
            ['label' => 'Tanggal mulai', 'value' => $visit->start_at->translatedFormat('l, d F Y')],
            ['label' => 'Tanggal selesai', 'value' => $visit->end_at->translatedFormat('l, d F Y')],
        ];

        return [
            'visit' => $this->visit($visit),
            'monev' => $history ? ['reportComplete' => $history['reportComplete'], 'report' => $history['report']] : null,
            'facts' => $history ? [
                ...$dates,
                ['label' => 'Semester', 'value' => 'Semester '.$history['semester']],
            ] : [
                ['label' => 'Nomor surat', 'value' => $visit->letter_number ?: 'Belum dicantumkan'],
                ['label' => 'Putaran persetujuan', 'value' => 'Putaran '.$visit->approval_round],
                ...$dates,
                ['label' => 'PIC unit kerja', 'value' => $this->picLabel($visit->picUnitKerja)],
                ['label' => 'Direktorat PIC', 'value' => $visit->picUnitKerja?->direktorat?->nama_direktorat ?: 'Belum tersedia'],
                ['label' => 'Keperluan', 'value' => $visit->purpose, 'full' => true],
                ...($visit->cancelled_reason ? [['label' => 'Alasan pembatalan', 'value' => $visit->cancelled_reason, 'full' => true]] : []),
            ],
            'destinations' => $history ? array_map(fn (array $office): array => [
                'id' => $office['id'],
                'code' => null,
                'name' => $office['name'],
                'location' => $office['region'],
            ], $history['offices']) : $visit->destination_list->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'code' => $unit->kode_unit,
                'name' => $unit->nama_unit_kerja,
                'location' => $this->place($unit),
            ])->all(),
            'participants' => $history ? array_map(fn (array $member): array => [
                'id' => $member['id'],
                'name' => $member['name'],
                'unit' => implode(' · ', array_filter([$member['role'], $member['committee']])),
            ], $history['members']) : $visit->participants->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => $employee->name,
                'unit' => $employee->organizational_unit ?: 'Unit belum tersedia',
            ])->all(),
            'actions' => [
                'edit' => $this->actionUrl($canEdit, 'kunjungan.visits.edit', [$visit]),
                'resubmit' => $this->actionUrl($canEdit && $visit->status === VisitStatus::REJECTED, 'kunjungan.visits.resubmit', [$visit]),
                'approve' => $this->actionUrl($canApprove, 'kunjungan.approvals.approve', [$visit]),
                'reject' => $this->actionUrl($canApprove, 'kunjungan.approvals.reject', [$visit]),
                'cancel' => $this->actionUrl(Gate::allows('cancel', $visit), 'kunjungan.visits.cancel', [$visit]),
                'finish' => $this->actionUrl(Gate::allows('finish', $visit), 'kunjungan.visits.finish', [$visit]),
                'upload' => $this->actionUrl(Gate::allows('uploadReport', $visit), 'kunjungan.reports.store', [$visit]),
            ],
            'uploadLabel' => $currentReport?->status === VisitReportStatus::Rejected
                ? 'Unggah perbaikan laporan'
                : 'Unggah laporan kunjungan',
            'approvals' => $visit->approvals->sortBy('round')->map(fn (VisitApproval $approval): array => [
                'id' => $approval->id,
                'title' => 'Putaran '.$approval->round.' · '.($approval->decision === VisitStatus::APPROVED->value ? 'Disetujui' : 'Ditolak'),
                'notes' => $approval->notes ?: 'Tanpa catatan.',
                'actor' => $actorNames[$approval->acted_by_user_id] ?? 'Moderator',
                'time' => $approval->decided_at?->translatedFormat('d M Y, H:i').' WIB',
            ])->values()->all(),
            'logs' => $visit->statusLogs->map(fn (VisitStatusLog $log): array => [
                'id' => $log->id,
                'title' => $log->changes ? 'Data kunjungan diperbarui' : $log->to_status->label(),
                'notes' => $log->notes,
                'actor' => $log->actor_user_id ? ($actorNames[$log->actor_user_id] ?? 'Pengguna') : null,
                'time' => $log->created_at?->translatedFormat('d M Y, H:i').' WIB',
                'changes' => collect($log->changes)->map(fn (array $change, string $label): array => [
                    'label' => $label,
                    'from' => $this->changeText($change['from'] ?? null),
                    'to' => $this->changeText($change['to'] ?? null),
                ])->values()->all(),
            ])->all(),
            'reports' => $visit->reports->map(fn (VisitReport $report): array => [
                ...$this->report($visit, $report),
                'uploader' => $actorNames[$report->uploaded_by_user_id] ?? 'Pengguna',
                'notes' => $report->review_notes,
                'download' => route('kunjungan.reports.download', [$visit, $report]),
            ])->all(),
        ];
    }

    public function approvals(LengthAwarePaginator $visits, LengthAwarePaginator $reports, array $stats): array
    {
        return [
            'stats' => $stats,
            'plans' => $visits->getCollection()->map(fn (Visit $visit): array => [
                ...$this->visit($visit),
                'submitted' => $visit->submitted_at?->diffForHumans() ?? 'pada waktu yang tidak tercatat',
                'approve' => route('kunjungan.approvals.approve', $visit),
                'reject' => route('kunjungan.approvals.reject', $visit),
            ])->all(),
            'reports' => $reports->getCollection()->map(fn (VisitReport $report): array => [
                ...$this->report($report->visit, $report),
                'visitId' => $report->visit->id,
                'number' => $report->visit->visit_number,
                'title' => $report->visit->title,
                'visitUrl' => route('kunjungan.visits.show', $report->visit),
                'destination' => $report->visit->destination_list->first()?->nama_unit_kerja,
                'city' => $report->visit->destination_list->first()?->kab_kota,
            ])->all(),
            'planPagination' => $this->pagination($visits->withQueryString()->fragment('antrean-rencana')),
            'reportPagination' => $this->pagination($reports->withQueryString()->fragment('antrean-laporan')),
        ];
    }

    public function calendar(
        User $user,
        CarbonImmutable $month,
        Collection $days,
        Collection $eventsByDate,
        Collection $visits,
        ?Employee $selectedEmployee,
        Collection $employees,
    ): array {
        $monthLink = fn (CarbonImmutable $date): string => route('kunjungan.calendar', [
            'month' => $date->format('Y-m'),
            'employee_id' => $selectedEmployee?->id,
        ]);

        return [
            'month' => $month->format('Y-m'),
            'monthLabel' => $month->translatedFormat('F Y'),
            'previousUrl' => $monthLink($month->subMonth()),
            'nextUrl' => $monthLink($month->addMonth()),
            'currentUrl' => $monthLink(CarbonImmutable::now()),
            'personal' => ! $user->canViewAllVisits(),
            'selectedEmployee' => $selectedEmployee?->id,
            'employees' => $employees->map(fn (Employee $employee): array => $this->option(
                $employee->id, $employee->name.' · '.($employee->organizational_unit ?: 'Unit belum tersedia'),
            ))->all(),
            'days' => $days->map(function (CarbonImmutable $day) use ($eventsByDate, $month): array {
                $date = $day->toDateString();
                $events = $eventsByDate[$date];

                return [
                    'date' => $date,
                    'label' => $day->translatedFormat('l, d F Y'),
                    'day' => $day->day,
                    'outside' => ! $day->isSameMonth($month),
                    'today' => $day->isToday(),
                    'events' => $events->take(3)->map(fn (Visit $visit): array => [
                        'id' => $visit->id,
                        'title' => $visit->title,
                        'url' => route('kunjungan.visits.show', $visit),
                        'timing' => $this->calendarTiming($visit),
                        'continues' => ! $visit->start_at->isSameDay($day),
                        'meta' => $visit->monev_history
                            ? 'Riwayat Monev · '.count($visit->monev_history['offices']).' lokasi'
                            : $this->picLabel($visit->picUnitKerja).' · '.$visit->destination_list->count().' lokasi',
                    ])->values()->all(),
                    'more' => max(0, $events->count() - 3),
                    'moreUrl' => route('kunjungan.visits.index', ['date_from' => $date, 'date_to' => $date]),
                ];
            })->all(),
            'summary' => [
                'upcoming' => $visits->filter(fn (Visit $visit): bool => $visit->start_at->isFuture())->count(),
                'past' => $visits->filter(fn (Visit $visit): bool => $visit->end_at->isPast())->count(),
                'total' => $visits->count(),
            ],
        ];
    }

    public function map(Collection $markers, array $sections): array
    {
        $labels = [
            'upcoming' => ['Kunjungan Mendatang', 'Rencana yang sudah disetujui.', VisitStatus::APPROVED],
            'ongoing' => ['Sedang Berlangsung', 'Agenda pada jadwal pelaksanaan.', VisitStatus::ONGOING],
            'waiting' => ['Menunggu Penyelesaian Laporan', 'Kunjungan yang masih dalam tahap pelaporan.', VisitStatus::WAITING_REPORT],
            'completed' => ['Kunjungan Selesai', 'Kunjungan yang sudah selesai diproses.', VisitStatus::COMPLETED],
        ];

        return [
            'markers' => $markers->values()->all(),
            'tileUrl' => config('services.map_tile_url'),
            'sections' => collect($labels)->map(fn (array $section, string $key): array => [
                'title' => $section[0],
                'description' => $section[1],
                'url' => route('kunjungan.visits.index', ['status' => $section[2]->value]),
                'visits' => $sections[$key]->map(fn (Visit $visit): array => $this->visit($visit))->all(),
            ])->values()->all(),
        ];
    }

    public function employees(LengthAwarePaginator $employees): array
    {
        return [
            'url' => route('kunjungan.employees.index'),
            'values' => $this->queryValues(['search', 'status']),
            'rows' => $employees->getCollection()->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'userId' => $employee->sidewas_user_id,
                'name' => $employee->name,
                'email' => $employee->email,
                'role' => $employee->role_label,
                'unit' => $employee->organizational_unit,
                'directorate' => $employee->directorate,
                'status' => $employee->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'muted'],
            ])->all(),
            'pagination' => $this->pagination($employees),
        ];
    }

    private function visit(Visit $visit): array
    {
        $destinations = $visit->destination_list;
        $history = $visit->monev_history;
        $start = $visit->start_at;
        $end = $visit->end_at;

        return [
            'id' => $visit->id,
            'title' => $visit->title,
            'number' => $visit->visit_number,
            'round' => $visit->approval_round,
            'destination' => $history['offices'][0]['name'] ?? $destinations->first()?->nama_unit_kerja,
            'city' => $history['offices'][0]['region'] ?? $destinations->first()?->kab_kota,
            'moreDestinations' => max(0, ($history ? count($history['offices']) : $destinations->count()) - 1),
            'start' => $start->translatedFormat('d M Y'),
            'end' => $start->isSameDay($end) ? null : $end->translatedFormat('d M Y'),
            'day' => $start->day,
            'month' => $start->translatedFormat('M'),
            'date' => $start->toDateString(),
            'pic' => $this->picLabel($visit->picUnitKerja),
            'participants' => $history ? count($history['members']) : ($visit->participants_count ?? $visit->participants->count()),
            'monevReportComplete' => $history['reportComplete'] ?? null,
            'status' => $this->status($visit->status),
            'overdue' => (bool) $visit->is_overdue,
            'url' => route('kunjungan.visits.show', $visit),
        ];
    }

    private function report(Visit $visit, VisitReport $report): array
    {
        $review = Gate::allows('reviewReport', [$visit, $report]);

        return [
            'id' => $report->id,
            'version' => $report->version,
            'name' => $report->original_filename,
            'size' => number_format($report->file_size / 1024, 1).' KB',
            'date' => $report->uploaded_at?->translatedFormat('d M Y'),
            'time' => $report->uploaded_at?->format('H:i').' WIB',
            'status' => $this->status($report->status),
            'view' => route('kunjungan.reports.show', [$visit, $report]),
            'approve' => $this->actionUrl($review, 'kunjungan.reports.approve', [$visit, $report]),
            'reject' => $this->actionUrl($review, 'kunjungan.reports.reject', [$visit, $report]),
        ];
    }

    private function calendarTiming(Visit $visit): string
    {
        if ($visit->status === VisitStatus::PENDING) {
            return 'pending';
        }

        return $visit->start_at->isFuture() ? 'upcoming' : ($visit->end_at->isPast() ? 'past' : 'active');
    }

    private function pagination(LengthAwarePaginator $paginator): array
    {
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $pages = [1, $last];
        for ($page = max(1, $current - 1); $page <= min($last, $current + 1); $page++) {
            $pages[] = $page;
        }
        sort($pages);

        return [
            'current' => $current,
            'last' => $last,
            'firstItem' => $paginator->firstItem() ?? 0,
            'lastItem' => $paginator->lastItem() ?? 0,
            'total' => $paginator->total(),
            'previous' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
            'links' => array_map(
                fn (int $page): array => ['page' => $page, 'url' => $paginator->url($page)],
                array_values(array_unique($pages)),
            ),
        ];
    }

    /** @return array{label: string, tone: string} */
    private function status(VisitStatus|VisitReportStatus $status): array
    {
        return ['label' => $status->label(), 'tone' => $status->color()];
    }

    /** @return array{value: string, label: string} */
    private function option(int|string $value, string $label): array
    {
        return ['value' => (string) $value, 'label' => $label];
    }

    private function queryValues(array $keys): array
    {
        return array_combine($keys, array_map(fn (string $key): string => (string) request()->string($key), $keys));
    }

    private function actionUrl(bool $allowed, string $name, array $parameters = []): ?string
    {
        return $allowed ? route($name, $parameters) : null;
    }

    private function selectedIds(mixed $value): array
    {
        return collect($value)->filter(fn (mixed $id): bool => is_int($id) || is_string($id))
            ->map(fn (int|string $id): string => (string) $id)->values()->all();
    }

    private function picLabel(?UnitKerja $unit): string
    {
        return $unit ? implode(' · ', array_filter([$unit->kode_unit, $unit->nama_unit])) : 'Belum tersedia';
    }

    private function employeeContext(Employee $employee): string
    {
        return implode(' · ', array_filter([$employee->organizational_unit ?: 'Unit belum tersedia', $employee->role_label]));
    }

    private function place(Unit $unit): string
    {
        return implode(', ', array_filter([$unit->kab_kota, $unit->provinsi]));
    }

    private function changeText(mixed $value): string
    {
        return (is_array($value) ? implode(', ', $value) : (string) $value) ?: 'Kosong';
    }
}
