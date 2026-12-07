<?php

test('snp kompilasi groups sorted items by surat before pagination', function () {
    $rootPath = dirname(__DIR__, 2);

    $controller = file_get_contents($rootPath.'/app/Http/Controllers/Snp/KompilasiSnpController.php');
    $view = file_get_contents($rootPath.'/resources/views/layouts/snp/kompilasi.blade.php');
    $pagination = file_get_contents($rootPath.'/resources/views/layouts/partials/compact-pagination.blade.php');

    expect($controller)
        ->toContain('->paginateItems(')
        ->toContain('->sortByDesc(function ($item) {')
        ->toContain('$item->kompilasi?->updated_at?->timestamp')
        ->toContain('$latestUnitInput')
        ->toContain('$item->butir?->created_at?->timestamp');

    expect($view)
        ->not->toContain('{{ $kompilasiItems->links() }}')
        ->toContain('<x-snp-surat-list :paginator="$kompilasiItems"')
        ->toContain('$visibleDataUnit = $item->data_unit->take(2);')
        ->toContain('$remainingDataUnitCount')
        ->toContain('tanggapan lainnya')
        ->toContain('tindak lanjut lainnya');

    expect($pagination)
        ->toContain('$pageStart = max(1, min($currentPage - 2, $lastPage - 4));')
        ->toContain('$pageEnd = min($lastPage, $pageStart + 4);')
        ->toContain('...');
});

test('snp pages use compact pagination window', function () {
    $rootPath = dirname(__DIR__, 2);

    $views = [
        'perekaman' => [
            file_get_contents($rootPath.'/resources/views/layouts/snp/perekaman.blade.php'),
            'records',
        ],
        'tindak lanjut' => [
            file_get_contents($rootPath.'/resources/views/layouts/snp/tindak-lanjut.blade.php'),
            'tindakLanjutRows',
        ],
        'report' => [
            file_get_contents($rootPath.'/resources/views/layouts/snp/report/index.blade.php'),
            'records',
        ],
        'surat list' => [
            file_get_contents($rootPath.'/resources/views/components/snp-surat-list.blade.php'),
            'paginator',
        ],
    ];

    foreach ($views as [$source, $paginator]) {
        expect($source)
            ->toContain("@include('layouts.partials.compact-pagination', ['paginator' => \${$paginator}])")
            ->not->toContain("{{ \${$paginator}->links() }}")
            ->not->toContain("getUrlRange(1, \${$paginator}->lastPage())");
    }
});
