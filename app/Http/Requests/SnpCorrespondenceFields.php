<?php

namespace App\Http\Requests;

use App\Models\SnpReview;

class SnpCorrespondenceFields
{
    public const MEMO_LABELS = [
        'nomor_surat_direksi' => 'Nomor Memo',
        'tanggal_surat_direksi' => 'Tanggal Memo dari Direksi',
        'perihal_memo' => 'Perihal Memo',
    ];

    public const COMPILATION_LABELS = [
        'nomor_surat_direksi' => 'Nomor Surat Dari Direksi',
        'tanggal_surat' => 'Tanggal Surat',
        'perihal_surat' => 'Perihal Surat',
    ];

    public const REVIEW_LABELS = [
        'nomor_surat_direksi' => 'Nomor Surat dari Direksi yang Akan Direviu',
        'nomor_surat_reviu' => 'Nomor Surat Reviu',
        'tanggal_surat_reviu' => 'Tanggal Surat Reviu',
        'perihal_surat' => 'Perihal Surat',
    ];

    /** @return array<string, list<string>> */
    public static function compilationRules(): array
    {
        return [
            'nomor_surat_direksi' => ['nullable', 'string', 'max:255'],
            'tanggal_surat' => ['nullable', 'date_format:Y-m-d'],
            'perihal_surat' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, list<string>> */
    public static function reviewRules(SnpReview $review): array
    {
        if ($review->tahap_review !== 'tanggapan') {
            return ['nomor_surat_direksi' => ['required', 'string', 'max:255']];
        }

        return [
            'nomor_surat_direksi' => $review->nomorSuratDireksiDariKompilasi() !== null ? ['exclude'] : ['required', 'string', 'max:255'],
            'nomor_surat_reviu' => ['nullable', 'string', 'max:255'],
            'tanggal_surat_reviu' => ['nullable', 'date_format:Y-m-d'],
            'perihal_surat' => ['nullable', 'string', 'max:255'],
        ];
    }
}
