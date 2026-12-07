<?php

namespace App\Services;

use App\Models\SnpArsip;
use App\Models\SnpRecord;
use DateTimeInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class SnpReportColumns
{
    public const LETTER_FIELDS = [
        'nomor_surat' => 'Nomor Surat',
        'tanggal_surat' => 'Tanggal Surat',
        'perihal_surat' => 'Perihal Surat',
    ];

    public const CUSTOM_FIELDS = [
        ...self::LETTER_FIELDS,
        'jumlah_butir' => 'Jumlah Butir',
        'id_butir' => 'ID Butir SNP',
        'isi_butir' => 'Isi Butir SNP',
        'pic_utama' => 'PIC Unit Kerja Utama',
        'pic_pendukung' => 'PIC Unit Kerja Pendukung',
        'tanggapan_unit' => 'Tanggapan Unit Kerja',
        'tindak_lanjut_unit' => 'Tindak Lanjut Unit Kerja',
        'kompilasi_tanggapan' => 'Kompilasi Tanggapan',
        'kompilasi_tindak_lanjut' => 'Kompilasi Tindak Lanjut',
        'deliverable' => 'Deliverable',
        'dokumen' => 'Dokumen Pendukung',
        'jatuh_tempo' => 'Tanggal Jatuh Tempo',
        'komite' => 'PIC Komite Dewan Pengawas',
        'hasil_reviu' => 'Hasil Reviu Dewan Pengawas',
        'status' => 'Status Tindak Lanjut',
    ];

    public const DATE_FORMATS = [
        'lengkap' => 'Tanggal lengkap (DD/MM/YYYY)',
        'tanggal' => 'Tanggal saja (DD)',
        'bulan' => 'Bulan saja',
        'tahun' => 'Tahun saja',
    ];

    /** @param list<string> $fields */
    public static function letterOnly(array $fields): bool
    {
        return array_diff($fields, [...array_keys(self::LETTER_FIELDS), 'surat', 'jumlah_butir']) === [];
    }

    /**
     * @param  array{dateFormat?: string, groupedFields?: list<string>}  $options
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, int|string>
     */
    public static function values(SnpRecord|SnpArsip $record, array $options = [], ?array $snapshot = null, string $fullDateFormat = 'd/m/Y'): array
    {
        $letter = $snapshot ?? [
            'nomor_surat' => $record->nomor_surat,
            'tanggal_surat' => $record->tanggal_surat,
            'perihal' => $record->perihal_surat,
        ];
        $values = [
            'nomor_surat' => filled($letter['nomor_surat'] ?? null) ? $letter['nomor_surat'] : '-',
            'tanggal_surat' => self::formatDate($letter['tanggal_surat'] ?? null, $options['dateFormat'] ?? 'lengkap', $fullDateFormat),
            'perihal_surat' => filled($letter['perihal'] ?? null) ? $letter['perihal'] : '-',
        ];

        return [
            ...$values,
            'surat' => implode("\n", Arr::only($values, $options['groupedFields'] ?? array_keys(self::LETTER_FIELDS))),
            'jumlah_butir' => $record instanceof SnpArsip
                ? count($record->butir ?? [])
                : ($record->butir_snp_count ?? $record->butirSnp->count()),
        ];
    }

    private static function formatDate(string|DateTimeInterface|null $value, string $format, string $fullDateFormat): string
    {
        if (blank($value)) {
            return '-';
        }

        $date = Carbon::parse($value);

        return match ($format) {
            'tanggal' => $date->format('d'),
            'bulan' => $date->locale('id')->translatedFormat('F'),
            'tahun' => $date->format('Y'),
            default => $date->format($fullDateFormat),
        };
    }
}
