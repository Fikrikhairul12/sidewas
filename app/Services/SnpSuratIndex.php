<?php

namespace App\Services;

use App\Models\SnpButir;
use App\Models\SnpRecord;
use App\Models\SnpReview;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SnpSuratIndex
{
    public const PAGE_SIZES = [10, 25, 50];

    public function paginate(Builder $entries, Request $request, string $latestBy = 'id', ?Closure $present = null): LengthAwarePaginator
    {
        $model = $entries->getModel();
        $review = $model instanceof SnpReview;
        $matching = (clone $entries)->reorder()->select($model->qualifyColumn('id'), $model->qualifyColumn($review ? 'id_butir_snp' : 'id_snp'));
        if ($latestBy !== 'id') {
            $matching->addSelect($model->qualifyColumn($latestBy));
        }

        $letters = $model->getConnection()->query()->fromSub($matching->toBase(), 'matching_entries');
        $letterKey = 'matching_entries.id_snp';
        if ($review) {
            $letters->join('tb_butir_snp as surat_butir', 'surat_butir.id_butir_snp', '=', 'matching_entries.id_butir_snp');
            $letterKey = 'surat_butir.id_snp';
        }

        $perPage = $this->perPage($request);
        $paginator = $letters->selectRaw("$letterKey as id_snp, MAX(matching_entries.$latestBy) as latest_entry, MAX(matching_entries.id) as latest_id")
            ->groupBy($letterKey)->orderByDesc('latest_entry')->orderByDesc('latest_id')
            ->paginate($perPage)->withQueryString()->appends('per_page', $perPage);

        $letterIds = $paginator->getCollection()->pluck('id_snp')->all();
        $items = (clone $entries)->reorder($model->qualifyColumn($latestBy), 'desc');
        if ($latestBy !== 'id') {
            $items->orderByDesc($model->qualifyColumn('id'));
        }
        if ($review) {
            $items->whereHas('butir', fn (Builder $butir) => $butir->whereIn('id_snp', $letterIds));
        } else {
            $items->whereIn('id_snp', $letterIds);
        }
        $byLetter = $items->get()->groupBy(fn (SnpButir|SnpReview $entry): string => $this->butir($entry)->id_snp);

        return $paginator->setCollection($paginator->getCollection()
            ->map(fn (object $letter): ?array => $byLetter->has($letter->id_snp) ? $this->group($byLetter[$letter->id_snp], $present) : null)
            ->filter()->values());
    }

    public function paginateItems(Collection $items, Request $request): LengthAwarePaginator
    {
        $groups = $items->groupBy(fn (object $item): string => $this->butir($item)->id_snp)->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = $this->perPage($request);

        return (new LengthAwarePaginator(
            $groups->forPage($page, $perPage)->map(fn (Collection $items): array => $this->group($items))->values(),
            $groups->count(),
            $perPage,
            $page,
            ['path' => $request->url()],
        ))->withQueryString()->appends('per_page', $perPage);
    }

    public static function items(LengthAwarePaginator $groups): Collection
    {
        return $groups->getCollection()->flatMap(fn (array $group): Collection => $group['items']);
    }

    private function perPage(Request $request): int
    {
        $size = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);

        return in_array($size, self::PAGE_SIZES, true) ? $size : self::PAGE_SIZES[0];
    }

    /** @return array{record: SnpRecord, items: Collection, butirCount: int} */
    private function group(Collection $items, ?Closure $present = null): array
    {
        $butirs = $items->map(fn (object $entry): SnpButir => $this->butir($entry));

        return [
            'record' => $butirs->first()->record,
            'items' => $present ? $items->map($present) : $items,
            'butirCount' => $butirs->unique('id')->count(),
        ];
    }

    private function butir(object $entry): SnpButir
    {
        return $entry instanceof SnpButir ? $entry : $entry->butir;
    }
}
