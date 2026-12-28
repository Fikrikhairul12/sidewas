<?php

namespace App\Services;

use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MonevSnpReadService
{
    /** @param  array<string>|null  $unitCodes */
    public function monitoring(
        User $user,
        SnpDashboard $dashboard,
        ?string $status,
        int $page,
        ?string $keyword = null,
        ?array $unitCodes = null,
        ?string $committeeCode = null,
    ): array {
        $snapshot = $dashboard->snapshot(null);
        $entries = $snapshot['entries'];
        $context = $entries->pluck('items')->collapse();
        if (! $user->canCreateSnpKompilasi()) {
            $unitIds = array_map('intval', $user->unitKerjaIds());
            $committeeIds = array_map('intval', $user->komiteIds());
            $context = $context->filter(fn (array $item): bool => array_intersect($item['unit_ids'], $unitIds) !== []
                || array_intersect($item['committee_ids'], $committeeIds) !== []);
        }

        $counts = array_replace(array_fill_keys(array_keys(SnpDashboard::LABELS), 0), $context->countBy('state')->all());
        $filtered = $status === null ? $context : $context->where('state', $status);
        $normalize = static fn (?string $code): string => mb_strtoupper(trim($code ?? ''));

        if ($unitCodes !== null) {
            $codes = array_map($normalize, $unitCodes);
            $matchingUnits = $snapshot['units']
                ->filter(static fn (object $unit): bool => in_array($normalize($unit->kode_unit), $codes, true))
                ->keys()->all();
            $filtered = $filtered->filter(static fn (array $item): bool => array_intersect($item['unit_ids'], $matchingUnits) !== []);
        }

        if ($committeeCode !== null) {
            $code = $normalize($committeeCode);
            $matchingCommittees = collect($snapshot['committeeLabels'])
                ->filter(static fn (string $label, int $id): bool => $id > 0 && $normalize($label) === $code)
                ->keys()->all();
            $filtered = $filtered->filter(static fn (array $item): bool => array_intersect($item['committee_ids'], $matchingCommittees) !== []);
        }

        $keyword = trim($keyword ?? '');
        if ($keyword !== '') {
            $filtered = $this->searchMonitoring($filtered, $keyword);
        }

        $items = $filtered->forPage($page, 15)->values();
        $db = DB::connection('mysql_snp');
        $texts = $db->table('tb_butir_snp')->whereIn('id', $items->pluck('butir.id'))->pluck('butir_snp', 'id');
        $files = $db->table('tb_record')->whereIn('id', $items->pluck('record_id'))
            ->select('id')->selectRaw("NULLIF(dokumen, '') IS NOT NULL AS ada_dokumen, NULLIF(dokumen_memo, '') IS NOT NULL AS ada_dokumen_memo")
            ->get()->keyBy('id');

        $rows = $items->map(function (array $item) use ($texts, $files): array {
            $butir = $item['butir'];
            $record = $files->get($item['record_id']);
            $letter = $butir->record ?? null;

            return [
                'record_id' => $item['record_id'], 'butir_id' => $butir->id,
                'id_snp' => $butir->id_snp, 'id_butir_snp' => $butir->id_butir_snp,
                'nomor_surat' => $letter?->nomor_surat,
                'perihal_surat' => $this->plainText($letter?->perihal_surat),
                'tanggal_surat' => $letter?->tanggal_surat?->toDateString(),
                'butir_snp' => $this->plainText($texts->get($butir->id)),
                'status_butir' => $item['state'],
                'ada_dokumen' => (bool) $record?->ada_dokumen,
                'ada_dokumen_memo' => (bool) $record?->ada_dokumen_memo,
            ];
        });

        return [
            'ringkasan' => [
                'total_surat' => $user->canCreateSnpKompilasi() ? $entries->count() : $context->pluck('record_id')->unique()->count(),
                'total_butir' => $context->count(),
                'per_status' => $counts,
                'surat_jatuh_tempo_14_hari' => $this->countSnpCompilationsDueSoon($user),
            ],
            'status_labels' => SnpDashboard::LABELS,
            'filter_kode_unit_diterapkan' => $unitCodes !== null,
            'filter_kode_komite_diterapkan' => $committeeCode !== null,
            'jumlah_surat_hasil' => $filtered->pluck('record_id')->unique()->count(),
            'butir' => new LengthAwarePaginator($rows, $filtered->count(), 15, $page, ['path' => request()->url(), 'query' => request()->query()]),
        ];
    }

    private function searchMonitoring(Collection $items, string $keyword): Collection
    {
        $normalized = mb_strtolower($keyword);
        $exactLetters = $items->filter(static fn (array $item): bool => mb_strtolower(trim($item['butir']->id_snp ?? '')) === $normalized
            || mb_strtolower(trim($item['butir']->record->nomor_surat ?? '')) === $normalized
        );
        if ($exactLetters->isNotEmpty()) {
            return $exactLetters;
        }

        $exactItems = $items->filter(static fn (array $item): bool => mb_strtolower(trim($item['butir']->id_butir_snp ?? '')) === $normalized
        );
        if ($exactItems->isNotEmpty()) {
            return $exactItems;
        }

        [$matches, $remaining] = $items->partition(function (array $item) use ($keyword): bool {
            $butir = $item['butir'];
            $letter = $butir->record ?? null;

            return mb_stripos($butir->id_snp, $keyword) !== false
                || mb_stripos($letter->nomor_surat ?? '', $keyword) !== false
                || mb_stripos($this->plainText($letter?->perihal_surat), $keyword) !== false
                || mb_stripos($butir->id_butir_snp, $keyword) !== false;
        });

        if ($remaining->isEmpty()) {
            return $matches;
        }

        $matchedIds = $matches->pluck('butir.id')->flip();
        $texts = DB::connection('mysql_snp')->table('tb_butir_snp')
            ->select('id', 'butir_snp')
            ->whereIntegerInRaw('id', $remaining->pluck('butir.id'))
            ->lazyById(500);
        foreach ($texts as $text) {
            if (mb_stripos($this->plainText($text->butir_snp), $keyword) !== false) {
                $matchedIds->put($text->id, true);
            }
        }

        return $items->filter(fn (array $item): bool => $matchedIds->has($item['butir']->id));
    }

    public function report(User $user, SnpDashboard $dashboard, bool $includeItems): array
    {
        $canReadWorkflow = DB::connection('mysql_snp')->getSchemaBuilder()->hasColumn('tb_record', 'periode_dewas');
        $states = $includeItems && $canReadWorkflow ? $dashboard->snapshot(null)['entries']->pluck('items')->collapse()->keyBy('butir.id') : collect();
        $all = $user->canCreateSnpKompilasi();
        $units = array_map('intval', $user->unitKerjaIds());
        $committees = array_map('intval', $user->komiteIds());
        $scope = function ($query) use ($all, $units, $committees): void {
            if (! $all) {
                $query->whereHas('butirPics', fn ($pics) => $pics->where(fn ($assignment) => $assignment
                    ->whereIn('unit_kerja_id', $units)->orWhereIn('komite_id', $committees)));
            }
        };

        $records = SnpRecord::query()
            ->when(! $all, fn ($query) => $query->whereHas('butirSnp', $scope))
            ->withCount(['butirSnp as jumlah_butir' => $scope])
            ->with(['butirSnp' => $scope])
            ->when($includeItems, fn ($query) => $query->with([
                'butirSnp.butirPics.unitKerja', 'butirSnp.butirPics.komite',
                'butirSnp.tanggapan', 'butirSnp.tindakLanjuts', 'butirSnp.kompilasis', 'butirSnp.reviews',
            ]))
            ->orderByDesc('tanggal_surat')->orderByDesc('id')
            ->get();

        return [
            'status_labels' => SnpDashboard::LABELS + ['draft' => 'Draft', 'terbit' => 'Terbit', 'dalam_proses' => 'Dalam Proses', 'diusulkan_tuntas' => 'Diusulkan Tuntas', 'selesai_tuntas' => 'Selesai Tuntas'],
            'surat' => $records->map(function ($record) use ($includeItems, $states): array {
                $letter = [
                    'record_id' => $record->id,
                    'id_snp' => $record->id_snp,
                    'nomor_surat' => $record->nomor_surat,
                    'tanggal_surat' => $record->tanggal_surat?->toDateString(),
                    'perihal_surat' => $record->perihal_surat,
                    'jumlah_butir' => $record->jumlah_butir,
                    'ada_dokumen' => filled($record->dokumen),
                    'ada_dokumen_memo' => filled($record->dokumen_memo),
                ];
                $letter['butir'] = $record->butirSnp->map(function ($butir) use ($record, $includeItems, $states): array {
                    $state = $states->get($butir->id);
                    $item = [
                        'butir_id' => $butir->id,
                        'id_butir_snp' => $butir->id_butir_snp,
                        'butir_snp' => $this->plainText($butir->butir_snp),
                        'status_butir' => $state['state'] ?? $butir->status,
                    ];
                    if (! $includeItems) {
                        return $item;
                    }

                    $pics = $butir->butirPics;
                    $unitNames = $pics->whereIn('jenis_pic', ['utama', 'pendukung'])->map(
                        fn ($pic) => $pic->unitKerja?->kode_unit
                    )->filter()->unique()->implode("\n");
                    $committees = $pics->where('jenis_pic', 'komite')->map(
                        fn ($pic) => $pic->komite?->kode_komite
                    )->filter()->unique()->implode("\n");

                    $labels = [
                        'Tanggapan Awal' => [$butir->tanggapan, 'tanggapan'],
                        'Tindak Lanjut' => [$butir->tindakLanjuts, 'tindak_lanjut'],
                        'Kompilasi' => [$butir->kompilasis, 'hasil_kompilasi'],
                    ];
                    $progress = [];
                    $deliverables = [];
                    foreach ($labels as $label => [$entries, $field]) {
                        foreach ($entries->sortBy('id') as $entry) {
                            $round = $entry->putaran_tl ? ' · Putaran '.$entry->putaran_tl : '';
                            $text = $this->plainText($entry->{$field});
                            if (filled($text)) {
                                $progress[] = $label.$round.":\n".$text;
                            }
                            $result = $this->plainText($entry->deliverables);
                            if (filled($result)) {
                                $deliverables[] = $label.$round.":\n".$result;
                            }
                        }
                    }
                    $reviews = $butir->reviews->sortBy('id')->map(function ($review): string {
                        $heading = trim(($review->tanggal_reviu?->format('d/m/Y') ?? '').' '.str_replace('_', ' ', $review->status ?? ''));

                        return trim($heading."\n".$this->plainText($review->hasil_review));
                    })->filter();
                    $deadline = $state['deadline'] ?? $record->jth_tempo;

                    return $item + [
                        'hasil_reviu' => $reviews->implode("\n\n"),
                        'komite_pic' => $committees,
                        'unit_kerja_tl' => $unitNames,
                        'progress_tl' => implode("\n\n", $progress),
                        'batas_waktu' => $deadline ? Carbon::parse($deadline)->format('d/m/Y') : '',
                        'deliverables' => implode("\n\n", $deliverables),
                    ];
                })->values();

                return $letter;
            })->values(),
        ];
    }

    public function countSnpCompilationsDueSoon(User $user): int
    {
        $perButir = $this->usesSnpButirStages();
        $query = $this->snpCompilationQuery($perButir);
        $this->scopeButir($query, $user);
        $this->whereActiveSnpStage($query, $perButir);

        $this->whereDueSoon($query, $this->isianUnitSnp());

        return $query->distinct()->count('surat.id');
    }

    private function whereDueSoon(Builder $query, Builder $isian): void
    {
        $today = now('Asia/Jakarta')->startOfDay();

        $query
            ->whereExists(fn (Builder $source) => $source->selectRaw('1')
                ->fromSub($isian, 'isian')
                ->whereColumn('isian.tahap_id', 'tahap.id')
                ->whereColumn('isian.butir_key', 'butir.id_butir_snp')
                ->whereColumn('isian.tahap_proses', 'tahap.tahap_proses'))
            ->whereNotIn('surat.status', ['tuntas', 'selesai_tuntas'])
            ->whereNotNull('tahap.tanggal_ditetapkan_at')
            ->where('tahap.jatuh_tempo', '>=', $today->toDateString())
            ->where('tahap.jatuh_tempo', '<', $today->copy()->addDays(15)->toDateString())
            ->where($this->whereKompilasiPending(...));
    }

    private function scopeButir(Builder $query, User $user): void
    {
        if ($user->canCreateSnpKompilasi()) {
            return;
        }

        $query->whereExists(fn (Builder $pic) => $pic->selectRaw('1')->from('tb_butir_pic as akses')
            ->whereColumn('akses.id_butir_snp', 'butir.id_butir_snp')
            ->where(fn (Builder $assignment) => $assignment
                ->whereIn('akses.unit_kerja_id', $user->unitKerjaIds())
                ->orWhereIn('akses.komite_id', $user->komiteIds())));
    }

    /** @return array<string, Collection> */
    public function snpCompilationFilterOptions(User $user): array
    {
        $connection = DB::connection('mysql');

        return [
            'direktorat' => $connection->table('tb_direktorat')->when(! $user->canCreateSnpKompilasi(), fn (Builder $query) => $query->whereIn('id', $connection->table('tb_unit_kerja')->select('direktorat_id')->whereIn('id', $user->unitKerjaIds())))->orderBy('nama_direktorat')->pluck('nama_direktorat', 'id'),
            'unit_kerja' => $connection->table('tb_unit_kerja')->when(! $user->canCreateSnpKompilasi(), fn (Builder $query) => $query->whereIn('id', $user->unitKerjaIds()))->orderBy('nama_unit')->get(['id', 'kode_unit', 'nama_unit'])
                ->mapWithKeys(fn (object $unit) => [$unit->id => $unit->kode_unit ? $unit->kode_unit.' - '.$unit->nama_unit : $unit->nama_unit]),
            'komite' => $connection->table('tb_komite')->when(! $user->canCreateSnpKompilasi(), fn (Builder $query) => $query->whereIn('id', $user->komiteIds()))->orderBy('nama_komite')->pluck('nama_komite', 'id'),
        ];
    }

    public function paginateKompilasiSnp(User $user, array $filters = []): LengthAwarePaginator
    {
        $connection = DB::connection('mysql_snp');
        $isian = $this->isianUnitSnp();

        $perButir = $this->usesSnpButirStages();
        $useWebRules = $user->canCreateSnpKompilasi() && IsianUnitTahapService::enabled('snp');
        $query = $this->snpCompilationQuery($perButir, useWebRules: $useWebRules);
        $this->scopeButir($query, $user);
        $this->filterSnpCompilations($query, $isian, $filters, $perButir);

        $query->select([
            'surat.id_snp', 'surat.id as record_id', 'surat.nomor_surat', 'surat.tanggal_surat', 'surat.perihal_surat',
            DB::raw("NULLIF(surat.dokumen, '') IS NOT NULL AS ada_dokumen"),
            DB::raw("NULLIF(surat.dokumen_memo, '') IS NOT NULL AS ada_dokumen_memo"),
            'butir.id as butir_id', 'butir.id_butir_snp', 'butir.butir_snp',
            'tahap.id as tahap_id', 'tahap.tahap_proses', 'tahap.nomor_putaran', 'tahap.penugasan_unit',
            'kompilasi.id as kompilasi_id', 'kompilasi.status as status_kompilasi', 'kompilasi.hasil_kompilasi',
            'kompilasi.deliverables as deliverables_kompilasi', 'kompilasi.salinan_konteks', 'kompilasi.dokumen as dokumen_kompilasi',
            'kompilasi.created_by as pembuat_kompilasi',
            $connection->getSchemaBuilder()->hasColumn('tb_kompilasi', 'komite_id')
                ? 'kompilasi.komite_id as komite_kompilasi'
                : DB::raw('NULL AS komite_kompilasi'),
        ]);

        $compileStages = [];
        if ($useWebRules) {
            $workflow = app(KompilasiTahapService::class);
            $inputs = app(IsianUnitTahapService::class);
            $candidates = SnpButir::query()->where('status', '!=', 'draft')
                ->with(['record.tahapAktif', 'record.tahapanProses', 'record.putaran', 'butirPics', 'kompilasis', 'reviews', 'tanggapanUnit', 'tindakLanjuts']);
            if ($perButir) {
                $candidates->with('tahapAktif')->whereNull('closed_review_id');
            }

            foreach ($candidates->lazyById(100) as $butir) {
                if ($workflow->canCompile($user, $butir)) {
                    $compileStages[$butir->id] = $inputs->activeStage($butir)?->id;
                }
            }

            $active = array_filter($compileStages, fn ($stageId) => $stageId !== null);
            $query->where(function (Builder $visible) use ($active): void {
                $visible->where('kompilasi.status', 'dalam_proses_reviu_dewas');
                foreach (array_unique($active) as $stageId) {
                    $visible->orWhere(fn (Builder $stage) => $stage->where('tahap.id', $stageId)
                        ->whereIn('butir.id', array_keys($active, $stageId, true)));
                }
            });

            $initialIds = array_keys($compileStages, null, true);
            if ($initialIds !== [] && ! in_array($filters['status'] ?? null, ['review_dewas', 'tl_direksi', 'tuntas', 'jatuh_tempo_14_hari'], true)) {
                $initial = $this->snpCompilationQuery($perButir, initial: true)->whereIn('butir.id', $initialIds)
                    ->select($query->columns)->selectRaw("'tanggapan_awal' AS initial_process");
                $this->filterSnpCompilations($initial, $isian, $filters, $perButir);

                $query->selectRaw('NULL AS initial_process')->unionAll($initial);
            }
        }

        $daftarKompilasi = $connection->query()->fromSub($query, 'daftar')
            ->orderByDesc('record_id')->orderByDesc('tahap_id')->orderBy('butir_id')
            ->paginate(5, ['*'], page: (int) ($filters['page'] ?? 1))->appends($filters);

        if ($daftarKompilasi->isEmpty()) {
            return $daftarKompilasi;
        }

        $isianHalaman = $connection->query()->fromSub($isian, 'isian')
            ->whereIn('tahap_id', $daftarKompilasi->pluck('tahap_id')->unique()->all())
            ->whereIn('butir_key', $daftarKompilasi->pluck('id_butir_snp')->unique()->all())
            ->orderBy('unit_kerja_id')
            ->get();
        $isianByTahap = $isianHalaman->groupBy(['tahap_id', 'butir_key', 'tahap_proses']);
        $unitSbd = DB::connection('mysql')->table('tb_unit_kerja')
            ->whereIn('id', $isianHalaman->pluck('unit_kerja_id')->unique()->all())
            ->get(['id', 'nama_unit', 'kode_unit'])
            ->keyBy('id');

        $picByButir = $connection->table('tb_butir_pic')
            ->whereIn('id_butir_snp', $daftarKompilasi->pluck('id_butir_snp')->unique()->all())
            ->whereIn('jenis_pic', ['utama', 'pendukung'])
            ->whereNotNull('unit_kerja_id')
            ->get(['id_butir_snp', 'unit_kerja_id'])
            ->groupBy('id_butir_snp');

        $unitIds = $user->canCreateSnpKompilasi() ? array_map('intval', $user->unitKerjaIds()) : [];
        $butirDenganAksesLampiran = $connection->table('tb_butir_pic')
            ->whereIn('id_butir_snp', $daftarKompilasi->pluck('id_butir_snp')->unique()->all())
            ->whereIn('unit_kerja_id', $unitIds)->distinct()->pluck('id_butir_snp')->flip();
        $committeeIds = $user->canAccessSnpReview() ? array_map('intval', $user->komiteIds()) : [];
        $canAccessCompilation = $user->canAccessSnpKompilasi();

        return $daftarKompilasi->through(function (object $row) use ($user, $isianByTahap, $unitSbd, $picByButir, $compileStages, $butirDenganAksesLampiran, $committeeIds, $canAccessCompilation): object {
            $row->tahap_proses ??= $row->initial_process ?? null;
            $row->boleh_kompilasi = array_key_exists($row->butir_id, $compileStages)
                && (string) $compileStages[$row->butir_id] === (string) $row->tahap_id;
            unset($row->initial_process);
            $penugasan = json_decode($row->penugasan_unit ?? '', true);
            $konteks = json_decode($row->salinan_konteks ?? '', true);
            $unitTahap = collect($penugasan[$row->id_butir_snp] ?? [])->keyBy('id');
            $unitKompilasi = collect($konteks['penugasan'] ?? [])->pluck('unit')->filter()->keyBy('id');

            $row->isian_unit = $isianByTahap->get($row->tahap_id)
                ?->get($row->id_butir_snp)
                ?->get($row->tahap_proses, collect()) ?? collect();

            $assigned = $unitKompilasi->keys();
            if ($assigned->isEmpty()) {
                $assigned = $unitTahap->keys();
            }
            if ($assigned->isEmpty()) {
                $assigned = $picByButir->get($row->id_butir_snp, collect())->pluck('unit_kerja_id');
            }

            $assigned = $assigned->map(fn ($id) => (int) $id)->filter()->unique();
            $row->jumlah_unit_pic = $assigned->count();
            $row->jumlah_unit_mengisi = $row->isian_unit->pluck('unit_kerja_id')
                ->map(fn ($id) => (int) $id)->unique()->intersect($assigned)->count();

            foreach ($row->isian_unit as $unit) {
                $master = $unitTahap->get($unit->unit_kerja_id) ?? $unitKompilasi->get($unit->unit_kerja_id, []);
                $unitLokal = $unitSbd->get($unit->unit_kerja_id);
                $unit->nama = $master['name'] ?? $master['nama'] ?? $unitLokal?->nama_unit ?? 'Unit kerja #'.$unit->unit_kerja_id;
                $unit->kode = $master['code'] ?? $master['kode'] ?? $unitLokal?->kode_unit;
                $unit->ada_dokumen = $butirDenganAksesLampiran->has($row->id_butir_snp)
                    && filled($unit->dokumen) && Storage::disk('public')->exists($unit->dokumen);
                unset($unit->dokumen);
                $unit->isi = $this->plainText($unit->isi);
                $unit->deliverables = $this->plainText($unit->deliverables);
            }

            $row->butir_snp = $this->plainText($row->butir_snp);
            $imageContent = $konteks['kompilasi']['isi'] ?? $row->hasil_kompilasi;
            $images = SnpButirContent::isRich($imageContent) ? app(SnpButirContent::class)->images($imageContent) : [];
            $row->gambar_kompilasi = collect($images)
                ->map(fn (array $image, int $index): array => ['index' => $index, 'width' => $image['width']])
                ->values();
            $row->hasil_kompilasi = $this->plainText($row->hasil_kompilasi);
            $row->deliverables_kompilasi = $this->plainText($row->deliverables_kompilasi);

            $mayDownloadCompilation = ($canAccessCompilation && (int) $row->pembuat_kompilasi === (int) $user->getKey())
                || ($row->komite_kompilasi !== null && in_array((int) $row->komite_kompilasi, $committeeIds, true));
            $disk = $row->salinan_konteks === null ? 'public' : 'local';
            $document = $disk === 'public' ? $row->dokumen_kompilasi : data_get($konteks, 'kompilasi.dokumen.path');
            $row->ada_dokumen_kompilasi = $mayDownloadCompilation && filled($document) && Storage::disk($disk)->exists($document);
            unset($row->salinan_konteks, $row->penugasan_unit, $row->dokumen_kompilasi, $row->pembuat_kompilasi, $row->komite_kompilasi);

            return $row;
        });
    }

    public function compilationImage(User $user, int $compilation, int $index): array
    {
        $query = DB::connection('mysql_snp')->table('tb_kompilasi as kompilasi')
            ->join('tb_butir_snp as butir', 'butir.id_butir_snp', '=', 'kompilasi.id_butir_snp')
            ->join('tb_record as surat', 'surat.id_snp', '=', 'butir.id_snp')
            ->where('kompilasi.id', $compilation);
        $this->scopeButir($query, $user);
        $row = $query->first(['surat.id as record_id', 'kompilasi.hasil_kompilasi', 'kompilasi.salinan_konteks']);
        abort_unless($row, 404);

        $context = json_decode($row->salinan_konteks ?? '', true);
        $content = $context['kompilasi']['isi'] ?? $row->hasil_kompilasi;
        $image = app(SnpButirContent::class)->images($content)[$index] ?? null;
        abort_unless($image && $image['module'] === 'snp' && $image['record_id'] === (int) $row->record_id, 404);

        return $image;
    }

    private function whereKompilasiPending(Builder $query): void
    {
        $query->whereNull('kompilasi.id')->orWhere('kompilasi.status', 'belum_dikompilasi');
    }

    private function usesSnpButirStages(): bool
    {
        return DB::connection('mysql_snp')->getSchemaBuilder()->hasColumn('tb_butir_snp', 'tahap_aktif_id');
    }

    private function whereActiveSnpStage(Builder $query, bool $perButir): void
    {
        $query->where('tahap.status_pemetaan', 'terpetakan');

        if ($perButir) {
            $query->whereColumn('tahap.id', 'butir.tahap_aktif_id')
                ->whereNull('butir.closed_review_id')
                ->where('butir.status', '!=', 'draft')
                ->whereNotNull('tahap.nomor_putaran')
                ->where(fn (Builder $stage) => $stage->whereNull('tahap.butir_snp_id')
                    ->orWhere(fn (Builder $owned) => $owned->whereColumn('tahap.butir_snp_id', 'butir.id')
                        ->whereNull('tahap.archived_at')));

            return;
        }

        $query->whereColumn('tahap.id', 'surat.tahap_aktif_id')
            ->whereNull('tahap.archived_at')
            ->whereNull('surat.closed_at')
            ->where('surat.status', '!=', 'draft');
    }

    private function snpCompilationQuery(bool $perButir, bool $initial = false, bool $useWebRules = false): Builder
    {
        $query = DB::connection('mysql_snp')->table('tb_record as surat')
            ->leftJoin('tb_surat_tahap as tahap', fn ($join) => $join->on('tahap.record_id', '=', 'surat.id')
                ->when($initial, fn ($join) => $join->whereRaw('1 = 0')))
            ->join('tb_butir_snp as butir', 'butir.id_snp', '=', 'surat.id_snp')
            ->leftJoin('tb_kompilasi as kompilasi', function ($join): void {
                $join->whereRaw(<<<'SQL'
                    kompilasi.id = (
                        select max(k.id) from tb_kompilasi as k
                        where k.tahap_id = tahap.id
                            and k.id_butir_snp = butir.id_butir_snp
                            and k.tahap_kompilasi = case
                                when tahap.tahap_proses = 'tanggapan_awal' then 'tanggapan'
                                else 'tindak_lanjut'
                            end
                    )
                    SQL);
            });

        if ($initial) {
            return $query;
        }

        $query->whereIn('tahap.tahap_proses', ['tanggapan_awal', 'tindak_lanjut']);

        if ($useWebRules) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($perButir): void {
            $query->where('kompilasi.status', 'dalam_proses_reviu_dewas')
                ->orWhere(function (Builder $query) use ($perButir): void {
                    $this->whereActiveSnpStage($query, $perButir);
                    $query->where(fn (Builder $query) => $query->whereNull('kompilasi.status_bahan')
                        ->orWhere('kompilasi.status_bahan', '!=', 'perlu_rekonsiliasi'));
                });
        });
    }

    private function filterSnpCompilations(Builder $query, Builder $isian, array $filters, bool $perButir): void
    {
        $identity = DB::connection('mysql')->getDatabaseName();
        $query->when(isset($filters['direktorat']) || isset($filters['unit_kerja']), function (Builder $query) use ($filters, $identity): void {
            $query->whereExists(function (Builder $pic) use ($filters, $identity): void {
                $pic->selectRaw('1')->from('tb_butir_pic as pic')
                    ->whereColumn('pic.id_butir_snp', 'butir.id_butir_snp')
                    ->whereIn('pic.jenis_pic', ['utama', 'pendukung'])
                    ->when(isset($filters['unit_kerja']), fn (Builder $pic) => $pic->where('pic.unit_kerja_id', $filters['unit_kerja']))
                    ->when(isset($filters['direktorat']), fn (Builder $pic) => $pic
                        ->join($identity.'.tb_unit_kerja as unit', 'unit.id', '=', 'pic.unit_kerja_id')
                        ->where('unit.direktorat_id', $filters['direktorat']));
            });
        })
            ->when(isset($filters['komite']), fn (Builder $query) => $query->whereExists(fn (Builder $pic) => $pic
                ->selectRaw('1')->from('tb_butir_pic as pic')
                ->whereColumn('pic.id_butir_snp', 'butir.id_butir_snp')
                ->where('pic.jenis_pic', 'komite')->where('pic.komite_id', $filters['komite'])))
            ->when(isset($filters['status']), function (Builder $query) use ($filters, $perButir, $isian): void {
                match ($filters['status']) {
                    'belum_dikompilasi' => $query->where($this->whereKompilasiPending(...)),
                    'jatuh_tempo_14_hari' => $this->whereDueSoon($query, $isian),
                    'review_dewas' => $query->where('kompilasi.status', 'dalam_proses_reviu_dewas'),
                    'tl_direksi' => $query->where('tahap.tahap_proses', 'tindak_lanjut')
                        ->where($this->whereKompilasiPending(...)),
                    'tuntas' => $perButir
                        ? $query->whereNotNull('butir.closed_review_id')
                        : $query->whereRaw('('.self::STATUS_SURAT_SNP.') = ?', ['tuntas']),
                    default => $query,
                };
            })
            ->when(isset($filters['bulan']), fn (Builder $query) => $query->whereMonth('surat.tanggal_surat', $filters['bulan']))
            ->when(isset($filters['tahun']), fn (Builder $query) => $query->whereYear('surat.tanggal_surat', $filters['tahun']))
            ->when(isset($filters['kata_kunci']), function (Builder $query) use ($filters, $isian): void {
                $keyword = '%'.$filters['kata_kunci'].'%';
                $query->where(function (Builder $search) use ($keyword, $isian): void {
                    $search->whereLike('surat.id_snp', $keyword)
                        ->orWhereLike('surat.nomor_surat', $keyword)
                        ->orWhereLike('surat.perihal_surat', $keyword)
                        ->orWhereLike('butir.id_butir_snp', $keyword)
                        ->orWhereLike('butir.butir_snp', $keyword)
                        ->orWhereLike('kompilasi.hasil_kompilasi', $keyword)
                        ->orWhereLike('kompilasi.deliverables', $keyword)
                        ->orWhereExists(fn (Builder $source) => $source->selectRaw('1')
                            ->fromSub(clone $isian, 'sumber')
                            ->whereColumn('sumber.tahap_id', 'tahap.id')
                            ->whereColumn('sumber.butir_key', 'butir.id_butir_snp')
                            ->whereColumn('sumber.tahap_proses', 'tahap.tahap_proses')
                            ->where(fn (Builder $source) => $source->whereLike('sumber.isi', $keyword)->orWhereLike('sumber.deliverables', $keyword)));
                });
            });
    }

    private function isianUnitSnp(): Builder
    {
        $connection = DB::connection('mysql_snp');

        $tanggapan = $connection->table('tb_isian_unit_tahap as isian')
            ->join('tb_tanggapan as sumber', 'sumber.id', '=', 'isian.sumber_id')
            ->where('isian.tabel_sumber', 'tb_tanggapan')
            ->whereColumn('sumber.id_butir_snp', 'isian.butir_key')
            ->whereNull('sumber.submitted_after_close_at')
            ->selectRaw("isian.tahap_id, isian.butir_key, isian.unit_kerja_id, isian.sumber_id, sumber.dokumen, 'tanggapan_awal' as tahap_proses, sumber.tanggapan as isi, sumber.deliverables, null as jatuh_tempo");

        return $tanggapan->unionAll($connection->table('tb_isian_unit_tahap as isian')
            ->join('tb_tindak_lanjut as sumber', 'sumber.id', '=', 'isian.sumber_id')
            ->where('isian.tabel_sumber', 'tb_tindak_lanjut')
            ->whereColumn('sumber.id_butir_snp', 'isian.butir_key')
            ->whereNull('sumber.submitted_after_close_at')
            ->selectRaw("isian.tahap_id, isian.butir_key, isian.unit_kerja_id, isian.sumber_id, sumber.dokumen, 'tindak_lanjut' as tahap_proses, sumber.tindak_lanjut as isi, sumber.deliverables, sumber.jth_tempo as jatuh_tempo"));
    }

    private function plainText(?string $value): string
    {
        $text = preg_replace('~<br\s*/?>|</(?:p|div|li)>~i', "\n", $value ?? '');

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private const STATUS_SURAT_SNP = <<<'SQL'
                case
                    when surat.id is null then null
                    when surat.closed_at is not null or surat.status in ('tuntas', 'selesai_tuntas') then 'tuntas'
                    when surat.status = 'draft' then 'draft'
                    when surat.status = 'dalam_proses_reviu_dewas' or exists (
                        select 1
                        from tb_kompilasi as kompilasi
                        where kompilasi.tahap_id = surat.tahap_aktif_id
                            and kompilasi.status = 'dalam_proses_reviu_dewas'
                    ) then 'review_dewas'
                    else 'tl_direksi'
                end
        SQL;
}
