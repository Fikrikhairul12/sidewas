<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Models\Komite;
use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Models\UnitKerja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SnpPerekamanList
{
    public const PAGE_SIZES = [5, 10, 25, 50];

    private const DEFAULT_PAGE_SIZE = 10;

    public function __construct(private SnpButirContent $content) {}

    public function arsipTersedia(): bool
    {
        $arsip = new SnpArsip;

        return $arsip->getConnection()->getSchemaBuilder()->hasTable($arsip->getTable());
    }

    public function paginate(Builder $records, Request $request, bool $arsipTersedia, ?int $perPage = null): LengthAwarePaginator
    {
        if ($perPage === null) {
            $requestedSize = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
            $perPage = in_array($requestedSize, self::PAGE_SIZES, true) ? $requestedSize : self::DEFAULT_PAGE_SIZE;
        }

        $archiveQuery = $this->filteredArchives($request, $arsipTersedia);
        if ($archiveQuery === null) {
            return $records->latest()->orderByDesc('id')->paginate($perPage)->withQueryString();
        }

        $activeRows = (clone $records)->toBase()->select('tb_record.id', 'tb_record.created_at')->selectRaw('0 as arsip');
        $archiveRows = $archiveQuery->toBase()->select('id', 'created_at')->selectRaw('1 as arsip');
        $page = $records->getModel()->getConnection()->query()
            ->fromSub($activeRows->unionAll($archiveRows), 'perekaman')
            ->orderByDesc('created_at')->orderByDesc('id')->orderBy('arsip')
            ->paginate($perPage)->withQueryString();

        $ids = $page->getCollection()->groupBy('arsip');
        $active = $records->whereKey($ids->get(0, collect())->pluck('id')->all())->get()->keyBy('id');
        $archives = SnpArsip::query()->with(['cluster', 'subCluster', 'creator'])
            ->whereKey($ids->get(1, collect())->pluck('id')->all())->get()->keyBy('id');

        return $page->through(fn (object $row): ?Model => ($row->arsip ? $archives : $active)->get($row->id))
            ->setCollection($page->getCollection()->filter()->values());
    }

    /** @param Collection<int, SnpArsip> $archives */
    public function detailArsip(Collection $archives): array
    {
        if ($archives->isEmpty()) {
            return [];
        }

        $butirs = $archives->flatMap(fn (SnpArsip $arsip): array => $arsip->butir);
        $unitIds = $butirs->flatMap(fn (array $butir): array => [
            $butir['unit_kerja_utama_id'] ?? null,
            ...($butir['unit_kerja_pendukung_id'] ?? []),
        ])->filter()->unique()->all();
        $units = UnitKerja::query()->whereKey(array_values($unitIds))->get(['id', 'nama_unit', 'kode_unit'])
            ->mapWithKeys(fn (UnitKerja $unit): array => [$unit->id => $this->namaMaster($unit->kode_unit, $unit->nama_unit)]);
        $committees = Komite::query()->whereKey($butirs->pluck('komite_id')->filter()->unique()->values()->all())
            ->get(['id', 'nama_komite', 'kode_komite'])
            ->mapWithKeys(fn (Komite $komite): array => [$komite->id => $this->namaMaster($komite->kode_komite, $komite->nama_komite)]);

        return $archives->mapWithKeys(function (SnpArsip $arsip) use ($units, $committees): array {
            $rounds = collect($arsip->putaranPerButir());
            $initial = $rounds->filter(fn (array $round): bool => in_array($round['nomor_putaran'] ?? null, [0, '0'], true))
                ->first(fn (array $round): bool => filled($round['mulai'] ?? null) || filled($round['batas'] ?? null));
            $status = $arsip->statusSuratArsip();
            $start = $initial['mulai'] ?? null;
            $due = $initial['batas'] ?? null;

            $items = collect($arsip->butir)->values()->map(function (array $butir, int $index) use ($arsip, $rounds, $units, $committees): array {
                $decision = $arsip->keputusanButir($butir['key'], $rounds->all());

                return [
                    'id' => $butir['key'],
                    'id_butir_snp' => 'Butir '.($index + 1),
                    'butir_snp' => $butir['butir_snp'] ?? null,
                    'closed' => SnpButirWorkflow::terminal($decision),
                    'status_label' => ReviuStatus::tryFrom($decision ?? '')?->label() ?? 'Dalam proses',
                    'putaran' => $rounds->where('butir_key', $butir['key'])->map(fn (array $round): array => [
                        'key' => $round['key'],
                        'label' => match (true) {
                            in_array($round['nomor_putaran'], [0, '0'], true) => 'Tanggapan Awal',
                            $round['nomor_putaran'] === null => 'Tindak Lanjut',
                            default => 'Tindak Lanjut '.$round['nomor_putaran'],
                        },
                        'mulai' => empty($round['mulai']) ? null : Carbon::parse($round['mulai'])->format('d/m/Y'),
                        'batas' => empty($round['batas']) ? null : Carbon::parse($round['batas'])->format('d/m/Y'),
                        'keputusan' => ReviuStatus::tryFrom($round['riwayat'][$butir['key']]['reviu']['status'] ?? '')?->label(),
                    ])->values()->all(),
                    'ringkasan' => Str::limit($this->content->plain($butir['butir_snp'] ?? null), 90),
                    'pic_utama' => $units->get($butir['unit_kerja_utama_id'] ?? '', '-'),
                    'pic_pendukung' => collect($butir['unit_kerja_pendukung_id'] ?? [])
                        ->map(fn ($id) => $units->get($id))->filter()->values()->all(),
                    'komite' => $committees->get($butir['komite_id'] ?? '', '-'),
                ];
            });

            return [$arsip->id => [
                'id_snp' => filled($arsip->nomor_surat) ? SnpRecord::generateIdSnp($arsip->nomor_surat) : 'Arsip tanpa nomor',
                'status' => $status,
                'status_label' => SnpButirWorkflow::statusLabel($status),
                'arsip_tag' => SnpArsip::TAG,
                'closed_count' => $items->where('closed', true)->count(),
                'dates' => ($start || $due) ? [
                    'label' => 'Tanggapan Awal',
                    'mulai' => $start ? Carbon::parse($start)->format('d/m/Y') : null,
                    'batas' => $due ? Carbon::parse($due)->format('d/m/Y') : '-',
                    'verified' => true,
                ] : null,
                'cluster' => $arsip->cluster?->nama_cluster,
                'sub_cluster' => $arsip->subCluster?->nama_sub_cluster,
                'butirs' => $items->all(),
            ]];
        })->all();
    }

    public function filteredArchives(Request $request, bool $arsipTersedia): ?Builder
    {
        if (! $arsipTersedia || $request->filled('keterlambatan')) {
            return null;
        }

        $query = SnpArsip::query();
        if ($request->filled('status')) {
            if (! $query->getConnection()->getSchemaBuilder()->hasColumn($query->getModel()->getTable(), 'status')) {
                return null;
            }

            app(SuratAwalStatusService::class)->applyFilter($query, $request->string('status')->toString());
        }
        if ($request->filled('tanggal_mulai')) {
            $query->whereDate('tanggal_surat', '>=', $request->tanggal_mulai);
        }
        if ($request->filled('tanggal_selesai')) {
            $query->whereDate('tanggal_surat', '<=', $request->tanggal_selesai);
        }
        foreach (['cluster_id', 'sub_cluster_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        if ($request->filled('keyword')) {
            $keyword = $request->string('keyword')->trim()->toString();
            $pattern = '%'.$keyword.'%';
            $sqlite = $query->getConnection()->getDriverName() === 'sqlite';

            $query->where(function (Builder $search) use ($keyword, $pattern, $sqlite): void {
                $search->where('nomor_surat', 'like', $pattern)->orWhere('perihal_surat', 'like', $pattern);
                if (Str::endsWith(Str::upper($keyword), '-SNP')) {
                    $search->orWhere('nomor_surat', mb_substr($keyword, 0, -4));
                }
                $search->orWhereRaw($sqlite
                    ? "EXISTS (SELECT 1 FROM json_each(tb_arsip_snp.butir) AS butir_arsip WHERE json_extract(butir_arsip.value, '$.butir_snp') LIKE ?)"
                    : "JSON_SEARCH(LOWER(butir), 'one', LOWER(?), NULL, '$[*].butir_snp') IS NOT NULL", [$pattern]);
            });
        }
        foreach (['direktorat_id', 'unit_kerja_utama_id', 'unit_kerja_pendukung_id', 'komite_id'] as $field) {
            if ($request->filled($field)) {
                $this->filterPenugasan($query, $field, $request->integer($field));
            }
        }

        return $query;
    }

    private function filterPenugasan(Builder $query, string $field, int $id): void
    {
        $multiple = $field === 'unit_kerja_pendukung_id';
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $condition = $multiple
                ? "JOIN json_each(butir_arsip.value, '$.unit_kerja_pendukung_id') AS pic ON 1 = 1 WHERE CAST(pic.value AS TEXT) = ?"
                : "WHERE CAST(json_extract(butir_arsip.value, '$.".$field."') AS TEXT) = ?";
            $query->whereRaw('EXISTS (SELECT 1 FROM json_each(tb_arsip_snp.butir) AS butir_arsip '.$condition.')', [(string) $id]);

            return;
        }

        $query->where(fn (Builder $assignment) => $assignment
            ->whereJsonContains('butir', [[$field => $multiple ? [$id] : $id]])
            ->orWhereJsonContains('butir', [[$field => $multiple ? [(string) $id] : (string) $id]]));
    }

    private function namaMaster(?string $kode, string $nama): string
    {
        return filled($kode) ? $kode.' - '.$nama : $nama;
    }
}
