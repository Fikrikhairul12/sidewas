<?php

namespace App\View;

use App\Models\User;
use App\Services\IsianUnitTahapService;
use App\Services\ReviuPutaranService;

class SnpNavigation
{
    /** @return list<array{label: string, route: string, match: string}> */
    public static function links(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $perekaman = $user->canAccessSnpPerekaman();
        $showTindakLanjut = ! ReviuPutaranService::enabled('snp') || IsianUnitTahapService::enabled('snp');
        $links = [
            ['Dashboard', 'snp.dashboard', 'snp.dashboard', $perekaman],
            ['Detil TL SNP', 'snp.dashboard.detail', 'snp.dashboard.detail', $perekaman],
            ['Perekaman', 'snp.perekaman', 'snp.perekaman', $perekaman],
            ['Arsip SNP', 'snp.arsip.index', 'snp.arsip.*', $user->canManageSnpArchive()],
            ['Tanggapan', 'snp.tanggapan.index', 'snp.tanggapan.*', $user->canAccessSnpTanggapan()],
            ['Kompilasi', 'snp.kompilasi.index', 'snp.kompilasi.*', $user->canAccessSnpKompilasi()],
            ['Reviu', 'snp.reviu.index', 'snp.reviu.*', $user->canAccessSnpReview()],
            ['Tindak Lanjut', 'snp.tindak-lanjut.index', 'snp.tindak-lanjut.*', $showTindakLanjut && $user->canAccessSnpTindakLanjut()],
            ['Cetak Laporan', 'snp.report.index', 'snp.report.*', $user->canAccessSnpReport()],
        ];

        return collect($links)
            ->filter(fn (array $link): bool => $link[3])
            ->map(fn (array $link): array => ['label' => $link[0], 'route' => $link[1], 'match' => $link[2]])
            ->values()
            ->all();
    }
}
