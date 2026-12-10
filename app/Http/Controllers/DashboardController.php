<?php

namespace App\Http\Controllers;

use App\Enums\SuratStatus;
use App\Models\DjsnButir;
use App\Models\DjsnRecord;
use App\Models\EksternalButir;
use App\Models\EksternalRecord;
use App\Models\LogActivity;
use App\Models\RagabButir;
use App\Models\RagabRecord;
use App\Models\RawasButir;
use App\Models\RawasRecord;
use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\IsianUnitTahapService;
use App\Services\SnpButirWorkflow;
use App\Services\SuratAwalStatusService;
use App\Services\SuratTanggalService;
use App\View\SnpActivityDescriptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const WORKFLOWS = [
        'surat' => ['snp', 'djsn'],
        'butir' => ['rawas', 'ragab', 'eksternal'],
    ];

    private const INTERVALS = [
        'all' => 'Semua bulan',
        '1-3' => 'Januari – Maret',
        '4-6' => 'April – Juni',
        '7-9' => 'Juli – September',
        '10-12' => 'Oktober – Desember',
    ];

    private const BUTIR_STATUSES = [
        'terbit' => 'Terbit',
        'dalam_proses' => 'Dalam Proses',
        'diusulkan_tuntas' => 'Diusulkan Tuntas',
        'selesai_tuntas' => 'Selesai Tuntas',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $modules = $this->modules();
        $workflows = collect(self::WORKFLOWS)
            ->map(fn (array $codes) => collect($codes)
                ->filter(fn (string $code): bool => $user->canAccessType($code))
                ->mapWithKeys(fn (string $code): array => [$code => $modules[$code]['label']]))
            ->filter(fn (Collection $types): bool => $types->isNotEmpty());

        $requestedWorkflow = $request->string('alur')->toString();
        $requestedType = $request->string('jenis_rapat')->toString();
        $selectedWorkflow = $workflows->has($requestedWorkflow)
            ? $requestedWorkflow
            : ($workflows->search(fn (Collection $types): bool => $types->has($requestedType)) ?: $workflows->keys()->first());
        $workflowTypes = $workflows->get($selectedWorkflow ?? '', collect());
        $selectedType = $workflowTypes->has($requestedType) ? $requestedType : '';
        $activeTypeCodes = $selectedType !== '' ? collect([$selectedType]) : $workflowTypes->keys();
        $usesLetterStatus = $selectedWorkflow === 'surat';

        $statuses = $usesLetterStatus
            ? SuratStatus::options() + ['tuntas' => SuratStatus::labelFor('tuntas')]
            : self::BUTIR_STATUSES;
        $status = $request->string('status')->toString();
        if ($usesLetterStatus && $status === 'dalam_proses') {
            $status = SuratStatus::Proses->value;
        }
        $interval = $request->string('interval_bulan')->toString();
        $filters = [
            'jenis_rapat' => $selectedType,
            'interval_bulan' => isset(self::INTERVALS[$interval]) ? $interval : 'all',
            'status' => isset($statuses[$status]) ? $status : '',
            'unit_kerja_id' => $request->integer('unit_kerja_id') ?: null,
        ];

        $statusFilterOptions = [];
        if ($usesLetterStatus) {
            $statusService = new SuratAwalStatusService;
            foreach ($activeTypeCodes as $code) {
                $statusService->synchronizeModule($code);
            }
            foreach ($workflowTypes->keys() as $code) {
                $statusFilterOptions += $statusService->options($code);
            }
            if ($filters['status'] !== '') {
                $statusFilterOptions[$status] ??= $statuses[$status];
            }
        } elseif ($selectedWorkflow === 'butir') {
            $statusFilterOptions = $statuses;
        }

        $moduleStats = $activeTypeCodes->mapWithKeys(fn (string $code): array => [
            $code => $this->moduleStats($code, $modules[$code], $filters),
        ]);
        $statusColumn = $usesLetterStatus ? 'status_surat' : 'status_butir';
        $observedStatuses = $moduleStats
            ->flatMap(fn (array $module) => array_keys(array_filter($module[$statusColumn])))
            ->unique()
            ->mapWithKeys(fn (string $code): array => [$code => $code !== '' ? $this->statusLabel($code) : 'Status belum tercatat']);
        $statusDistribution = collect($statuses)->union($observedStatuses)
            ->only($observedStatuses->keys()->all())
            ->map(fn (string $label, string $code): array => [
                'label' => $label,
                'color' => match ($code) {
                    'draft' => '#94a3b8',
                    'proses', 'dalam_proses' => '#7062cc',
                    'diusulkan_tuntas' => '#c98128',
                    'selesai', 'selesai_tuntas' => '#187f64',
                    'tuntas' => '#668d32',
                    default => SuratStatus::colorFor($code),
                },
            ]);
        $recentActivities = $this->recentActivities($activeTypeCodes);

        return view('dashboard', [
            'workflows' => $workflows,
            'selectedWorkflow' => $selectedWorkflow,
            'workflowTypes' => $workflowTypes,
            'attentionRows' => $this->attentionRows($activeTypeCodes, $modules, $filters, $user),
            'filters' => $filters,
            'intervalOptions' => self::INTERVALS,
            'statusFilterOptions' => $statusFilterOptions,
            'statusDistribution' => $statusDistribution,
            'moduleStats' => $moduleStats,
            'recentActivities' => $recentActivities,
            'snpActivityDescriptions' => SnpActivityDescriptions::fromLogs($recentActivities),
            'unitKerjas' => $selectedWorkflow !== null ? UnitKerja::orderBy('nama_unit')->get(['id', 'kode_unit', 'nama_unit']) : collect(),
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function modules(): array
    {
        return [
            'snp' => [
                'label' => 'SNP',
                'record_model' => SnpRecord::class,
                'butir_model' => SnpButir::class,
                'record_key' => 'id_snp',
                'record_relation' => 'record',
                'butir_relation' => 'butirSnp',
                'butir_key' => 'id_butir_snp',
                'butir_text' => 'butir_snp',
            ],
            'ragab' => [
                'label' => 'Ragab',
                'record_model' => RagabRecord::class,
                'butir_model' => RagabButir::class,
                'record_key' => 'id_ragab',
                'record_relation' => 'record',
                'butir_relation' => 'butirRagab',
                'butir_key' => 'id_butir_ragab',
                'butir_text' => 'keputusan_ragab',
            ],
            'rawas' => [
                'label' => 'Rawas',
                'record_model' => RawasRecord::class,
                'butir_model' => RawasButir::class,
                'record_key' => 'id_rawas',
                'record_relation' => 'record',
                'butir_relation' => 'butirRawas',
                'butir_key' => 'id_butir_rawas',
                'butir_text' => 'keputusan_rawas',
            ],
            'djsn' => [
                'label' => 'DJSN',
                'record_model' => DjsnRecord::class,
                'butir_model' => DjsnButir::class,
                'record_key' => 'id_djsn',
                'record_relation' => 'record',
                'butir_relation' => 'butirDjsn',
                'butir_key' => 'id_butir_djsn',
                'butir_text' => 'butir_djsn',
            ],
            'eksternal' => [
                'label' => 'Rapat Eksternal',
                'record_model' => EksternalRecord::class,
                'butir_model' => EksternalButir::class,
                'record_key' => 'id_eksternal',
                'record_relation' => 'record',
                'butir_relation' => 'butirEksternal',
                'butir_key' => 'id_butir_eksternal',
                'butir_text' => 'keputusan_eksternal',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $module
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function moduleStats(string $typeCode, array $module, array $filters): array
    {
        $letterStatus = in_array($typeCode, self::WORKFLOWS['surat'], true);
        $recordStatuses = $this->recordQuery($module['record_model'], $module, $filters)
            ->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status')
            ->map(fn ($count): int => (int) $count)->all();
        $butirStatuses = $this->butirQuery($module, $filters)
            ->selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status')
            ->map(fn ($count): int => (int) $count)->all();
        $totalSurat = array_sum($recordStatuses);
        $totalButir = array_sum($butirStatuses);
        $statusSurat = array_replace(array_fill_keys($letterStatus ? [...array_keys(SuratStatus::options()), 'tuntas'] : ['draft', 'dalam_proses', 'tuntas'], 0), $recordStatuses);
        $statusButir = array_replace(array_fill_keys(array_keys(self::BUTIR_STATUSES), 0), $butirStatuses);
        $closedLetters = ($statusSurat['tindak_lanjut_sesuai'] ?? 0) + ($statusSurat['tidak_dapat_ditindaklanjuti'] ?? 0) + ($statusSurat['tuntas'] ?? 0) + ($statusSurat['selesai'] ?? 0);
        $progress = $letterStatus
            ? ($totalSurat > 0 ? round($closedLetters / $totalSurat * 100, 1) : 0)
            : ($totalButir > 0 ? round($statusButir['selesai_tuntas'] / $totalButir * 100, 1) : 0);

        return [
            'code' => $typeCode,
            'label' => $module['label'],
            'total_surat' => $totalSurat,
            'total_butir' => $totalButir,
            'jatuh_tempo' => $this->countOverdueButirs($module, $filters),
            'progress' => $progress,
            'uses_letter_status' => $letterStatus,
            'status_surat' => $statusSurat,
            'status_butir' => $statusButir,
        ];
    }

    /**
     * @param  class-string  $recordModel
     * @param  array<string, mixed>  $module
     * @param  array<string, mixed>  $filters
     */
    private function recordQuery(string $recordModel, array $module, array $filters): Builder
    {
        $query = $recordModel::query();
        $this->applyRecordFilters($query, $module, $filters);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $module
     * @param  array<string, mixed>  $filters
     */
    private function butirQuery(array $module, array $filters): Builder
    {
        $butirModel = $module['butir_model'];
        $query = $butirModel::query();

        $query->whereHas($module['record_relation'], function ($recordQuery) use ($module, $filters): void {
            $this->applyRecordFilters($recordQuery, $module, $filters);
        });

        $this->applyButirFilters($query, $filters, in_array($module['record_model'], [SnpRecord::class, DjsnRecord::class], true));

        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function applyButirFilters(Builder $query, array $filters, bool $letterStatus): void
    {
        if ($filters['unit_kerja_id'] !== null) {
            $query->whereHas('butirPics', fn (Builder $pics) => $pics->where('unit_kerja_id', $filters['unit_kerja_id']));
        }
        if (! $letterStatus && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
    }

    /**
     * @param  array<string, mixed>  $module
     * @param  array<string, mixed>  $filters
     */
    private function countOverdueButirs(array $module, array $filters): int
    {
        if (in_array($module['record_model'], [SnpRecord::class, DjsnRecord::class], true)) {
            $code = $module['record_model'] === SnpRecord::class ? 'snp' : 'djsn';
            if ($code === 'snp' && SnpButirWorkflow::enabled()) {
                return $this->butirQuery($module, $filters)->whereKey(app(SuratTanggalService::class)->lateButirIds())->count();
            }
            if (IsianUnitTahapService::enabled($code)) {
                $ids = app(SuratTanggalService::class)->lateRecordIds($code);

                return $this->butirQuery($module, $filters)->whereHas($module['record_relation'], fn ($record) => $record
                    ->where(fn ($overdue) => $overdue->whereIn('tb_record.id', $ids)->orWhere('status', 'belum_ditindaklanjuti')))
                    ->distinct()->count('id_'.$code);
            }

            return $this->butirQuery($module, $filters)->whereHas($module['record_relation'], function ($query): void {
                $query->whereNotIn('status', ['tindak_lanjut_sesuai', 'tidak_dapat_ditindaklanjuti', 'tuntas'])
                    ->whereDate('jth_tempo', '<', now()->toDateString());
            })->count();
        }

        return (clone $this->butirQuery($module, $filters))
            ->where('status', '!=', 'selesai_tuntas')
            ->whereHas($module['record_relation'], function ($recordQuery): void {
                $recordQuery->whereDate('jth_tempo', '<', now()->toDateString());
            })
            ->count();
    }

    /**
     * @param  Collection<int, string>  $activeTypeCodes
     * @param  array<string, array<string, mixed>>  $modules
     * @param  array<string, mixed>  $filters
     */
    private function attentionRows(Collection $activeTypeCodes, array $modules, array $filters, User $sender): Collection
    {
        return $activeTypeCodes
            ->flatMap(function (string $typeCode) use ($modules, $filters, $sender) {
                $module = $modules[$typeCode];
                $letterStatus = in_array($typeCode, ['snp', 'djsn'], true);

                $perButir = $typeCode === 'snp' && SnpButirWorkflow::enabled();

                return $this->butirQuery($module, $filters)
                    ->with([$module['record_relation'], 'butirPics'])
                    ->when($perButir, fn ($query) => $query->whereNull('closed_review_id')->with(['tahapAktif.riwayatTanggal', 'reviews']))
                    ->where(function ($query) use ($module, $letterStatus): void {
                        $query
                            ->whereHas($module['record_relation'], function ($recordQuery) use ($letterStatus): void {
                                if ($letterStatus && IsianUnitTahapService::enabled()) {
                                    $recordQuery->whereHas('tahapAktif', fn ($stage) => $stage->whereNotNull('tanggal_ditetapkan_at')
                                        ->where('jatuh_tempo', '<=', now('Asia/Jakarta')->addDays(14)->toDateString()));
                                } else {
                                    $recordQuery->whereDate('jth_tempo', '<=', now()->addDays(14)->toDateString());
                                }
                            })
                            ->when($letterStatus,
                                fn ($query) => $query->orWhereHas($module['record_relation'], fn ($recordQuery) => $recordQuery->whereIn('status', ['proses', 'proses_tindak_lanjut_belum_sesuai'])),
                                fn ($query) => $query->orWhereIn('status', ['dalam_proses', 'diusulkan_tuntas']));
                    })
                    ->when($letterStatus,
                        fn ($query) => $query->whereHas($module['record_relation'], fn ($recordQuery) => $recordQuery->whereNotIn('status', ['tindak_lanjut_sesuai', 'tidak_dapat_ditindaklanjuti', 'tuntas'])),
                        fn ($query) => $query->where('status', '!=', 'selesai_tuntas'))
                    ->latest()
                    ->limit(5)
                    ->get()
                    ->map(function ($butir) use ($typeCode, $module, $sender, $perButir): array {
                        $record = $butir->{$module['record_relation']};
                        $letterStatus = in_array($typeCode, ['snp', 'djsn'], true);
                        $recipientEmails = $this->picEmailsForButir($butir);
                        $dates = app(SuratTanggalService::class);
                        $deadline = $perButir ? $dates->deadline($butir->tahapAktif, $butir) : $dates->recordDeadline($record);

                        return [
                            'id' => $record->{$module['record_key']},
                            'jenis' => $module['label'],
                            'butir' => $butir->{$module['butir_key']},
                            'perihal' => str($record->perihal_surat ?? '-')->limit(60)->toString(),
                            'status' => $letterStatus ? $this->letterStatusLabel($record) : $this->statusLabel($butir->status),
                            'status_code' => $letterStatus ? $record->status : $butir->status,
                            'jatuh_tempo' => $deadline?->format('d/m/Y'),
                            'deadline_date' => $deadline?->toDateString(),
                            'overdue' => $deadline !== null && $deadline->toDateString() < now('Asia/Jakarta')->toDateString(),
                            'reminder_mailto' => $this->reminderMailto($recipientEmails, $sender, $record, $butir, $module),
                            'reminder_gmail_url' => $this->reminderGmailUrl($recipientEmails, $sender, $record, $butir, $module),
                            'reminder_recipients' => $recipientEmails,
                            'timestamp' => $deadline?->timestamp ?? PHP_INT_MAX,
                            'type_code' => $typeCode,
                        ];
                    });
            })
            ->sortBy('timestamp')
            ->take(6)
            ->values();
    }

    private function picEmailsForButir($butir): array
    {
        $butir->loadMissing('butirPics');

        $unitKerjaIds = $butir->butirPics
            ->pluck('unit_kerja_id')
            ->filter()
            ->unique()
            ->values();

        $komiteIds = $butir->butirPics
            ->pluck('komite_id')
            ->filter()
            ->unique()
            ->values();

        if ($unitKerjaIds->isEmpty() && $komiteIds->isEmpty()) {
            return [];
        }

        return User::query()
            ->whereNotNull('email')
            ->where(function ($query) use ($unitKerjaIds, $komiteIds): void {
                if ($unitKerjaIds->isNotEmpty()) {
                    $query->whereHas('unitKerja', function ($unitQuery) use ($unitKerjaIds): void {
                        $unitQuery
                            ->where('tb_user_unit_kerja.status', 'active')
                            ->whereIn('tb_unit_kerja.id', $unitKerjaIds);
                    });
                }

                if ($komiteIds->isNotEmpty()) {
                    $query->orWhereHas('komite', function ($komiteQuery) use ($komiteIds): void {
                        $komiteQuery
                            ->where('tb_user_komite.status', 'active')
                            ->whereIn('tb_komite.id', $komiteIds);
                    });
                }
            })
            ->pluck('email')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $recipientEmails
     * @param  array<string, mixed>  $module
     */
    private function reminderMailto(array $recipientEmails, User $sender, $record, $butir, array $module): ?string
    {
        if (empty($recipientEmails)) {
            return null;
        }

        $subject = 'Pengingat tindak lanjut '.$butir->{$module['butir_key']};
        $body = implode("\n", [
            'Yth. PIC terkait,',
            '',
            'Mohon ditindaklanjuti butir pengawasan berikut:',
            'Jenis Pengawasan: '.$module['label'],
            'No Surat: '.$record->{$module['record_key']},
            'ID Butir: '.$butir->{$module['butir_key']},
            'Perihal: '.($record->perihal_surat ?? '-'),
            'Status: '.(in_array($module['record_model'], [SnpRecord::class, DjsnRecord::class], true) ? $this->letterStatusLabel($record) : $this->statusLabel($butir->status)),
            'Jatuh Tempo: '.(app(SuratTanggalService::class)->recordDeadline($record)?->format('d/m/Y') ?? '-'),
            '',
            'Dikirim oleh: '.$sender->email,
        ]);

        $query = http_build_query([
            'cc' => $sender->email,
            'subject' => $subject,
            'body' => $body,
        ], '', '&', PHP_QUERY_RFC3986);

        return 'mailto:'.implode(',', $recipientEmails).'?'.$query;
    }

    /**
     * @param  array<int, string>  $recipientEmails
     * @param  array<string, mixed>  $module
     */
    private function reminderGmailUrl(array $recipientEmails, User $sender, $record, $butir, array $module): ?string
    {
        if (empty($recipientEmails)) {
            return null;
        }

        $subject = 'Pengingat tindak lanjut '.$butir->{$module['butir_key']};
        $body = implode("\n", [
            'Yth. PIC terkait,',
            '',
            'Mohon ditindaklanjuti butir pengawasan berikut:',
            'Jenis Pengawasan: '.$module['label'],
            'No Surat: '.$record->{$module['record_key']},
            'ID Butir: '.$butir->{$module['butir_key']},
            'Perihal: '.($record->perihal_surat ?? '-'),
            'Status: '.(in_array($module['record_model'], [SnpRecord::class, DjsnRecord::class], true) ? $this->letterStatusLabel($record) : $this->statusLabel($butir->status)),
            'Jatuh Tempo: '.(app(SuratTanggalService::class)->recordDeadline($record)?->format('d/m/Y') ?? '-'),
            '',
            'Dikirim oleh: '.$sender->email,
        ]);

        return 'https://mail.google.com/mail/?view=cm&fs=1&'.http_build_query([
            'to' => implode(',', $recipientEmails),
            'cc' => $sender->email,
            'su' => $subject,
            'body' => $body,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function recentActivities(Collection $activeTypeCodes): Collection
    {
        return LogActivity::with('user')
            ->whereIn('type_code', $activeTypeCodes)
            ->latest()
            ->limit(5)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $module
     * @param  array<string, mixed>  $filters
     */
    private function applyRecordFilters(Builder $query, array $module, array $filters): void
    {
        if ($filters['interval_bulan'] !== 'all') {
            [$startMonth, $endMonth] = array_map('intval', explode('-', $filters['interval_bulan']));
            $query->whereMonth('tanggal_surat', '>=', $startMonth)
                ->whereMonth('tanggal_surat', '<=', $endMonth);
        }

        $letterStatus = in_array($module['record_model'], [SnpRecord::class, DjsnRecord::class], true);
        if ($filters['unit_kerja_id'] !== null || (! $letterStatus && $filters['status'] !== '')) {
            $query->whereHas($module['butir_relation'], fn (Builder $butir) => $this->applyButirFilters($butir, $filters, $letterStatus));
        }
        if ($letterStatus && $filters['status'] !== '') {
            (new SuratAwalStatusService)->applyFilter($query, $filters['status']);
        }
    }

    private function letterStatusLabel(SnpRecord|DjsnRecord $record): string
    {
        return $record instanceof SnpRecord ? $record->statusLabel() : SuratStatus::labelFor($record->status);
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'draft' => 'Draft',
            'terbit' => 'Terbit',
            'dalam_proses', 'dalam_proses_tindak_lanjut', 'dalam_proses_reviu_dewas', 'dalam_proses_tindak_lanjut_direksi' => 'Dalam Proses',
            'diusulkan_tuntas' => 'Diusulkan Tuntas',
            'selesai', 'tuntas', 'selesai_tuntas' => 'Selesai Tuntas',
            default => str($status ?? '-')->replace('_', ' ')->title()->toString(),
        };
    }
}
