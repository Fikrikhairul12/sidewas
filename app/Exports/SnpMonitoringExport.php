<?php

namespace App\Exports;

use App\Services\SnpMonitoringData;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SnpMonitoringExport
{
    private const MONITORING = [
        'No', 'Tahun', 'Surat Dewan Pengawas', 'Butir', 'Detail SNP', 'Komite PIC', 'Unit Kerja TL',
        'Memo ke Unit Kerja (by SBD)', 'Memo Reminder ke Unit Kerja (by SDW)', 'Surat Direktur Utama (SBD)',
        'Memo Reminder ke Komite (by SDW)', 'Tindak Lanjut Dewan Pengawas (SDW)', 'Status',
    ];

    private const DETAIL = [
        'NO', 'NOMOR SURAT', 'TANGGAL & PERIHAL SURAT', 'ID BUTIR SNP', 'ISI BUTIR SNP', 'KOMITE',
        'PIC UNIT KERJA UTAMA', 'PIC UNIT KERJA PENDUKUNG', 'TANGGAPAN DIREKSI', 'Timeline',
        'DELIVERABLE', 'DOKUMEN PENDUKUNG', 'REVIU DEWAS', 'TGL. JATUH TEMPO', 'STATUS',
    ];

    private const MONITORING_WIDTHS = [3.88, 7.75, 14.75, 7.0, 72.0, 9.75, 13.5, 35.63, 29.0, 44.75, 39.63, 31.5, 24.0];

    private const DETAIL_WIDTHS = [4.0, 14.88, 16.88, 13.13, 41.75, 11.25, 21.88, 22.38, 76.5, 18.75, 39.63, 24.5, 62.38, 29.0, 23.63];

    private const MONITORING_FILL = 'E8F0FE';

    private const DETAIL_FILLS = ['E8F0FE', 'FFF8E1', 'E8F5E9', 'FCE4EC', 'F3E5F5', 'ECEFF1'];

    private const LINE_HEIGHT = 15.75;

    public function __construct(private SnpMonitoringData $data) {}

    public function writer(?int $year): Xlsx
    {
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('Montserrat')->setSize(11);
        $book->getProperties()->setTitle('Monitoring SNP Dewas')
            ->setSubject($year === null ? 'Semua tahun' : 'Tahun surat '.$year);

        $monitoring = $book->getActiveSheet()->setTitle('Monitoring');
        $detail = $book->createSheet()->setTitle('SNP Detil');
        $this->setup($monitoring, self::MONITORING, self::MONITORING_WIDTHS, 'FFF2CC', 'G2');
        $this->setup($detail, self::DETAIL, self::DETAIL_WIDTHS, 'FFE599', 'F2');

        $letters = $this->data->letters($year);
        $detailFills = $this->detailFills($letters->count());

        $monitoringRow = $detailRow = 2;
        foreach ($letters as $index => $letter) {
            $monitoringStart = $monitoringRow;
            $detailStart = $detailRow;
            $subject = implode("\n", array_filter([$letter['date']?->format('d/m/Y'), $letter['subject']]));

            $items = $letter['items']->isEmpty() ? [null] : $letter['items'];
            foreach ($items as $item) {
                $status = $item === null ? $letter['status'] : SnpMonitoringData::STATUSES[$item['status']];
                $units = implode("\n", array_filter([$item['primary'] ?? null, $item['support'] ?? null]));
                $documents = implode("\n", array_unique(array_filter([
                    ...explode("\n", $letter['documents']), ...explode("\n", $item['documents'] ?? ''),
                ])));
                $firstMonitoringRow = $monitoringRow === $monitoringStart;
                $monitoringRow = $this->append($monitoring, $monitoringRow, [
                    $firstMonitoringRow ? $index + 1 : null,
                    $firstMonitoringRow ? $letter['date']?->year : null,
                    $firstMonitoringRow ? $letter['number'] : null,
                    $item['short_id'] ?? null, $item['content'] ?? null, $item['committee'] ?? null, $units,
                    $firstMonitoringRow ? $letter['memo'] : null, null,
                    $item['director_letters'] ?? null, null, $item['review_outcome'] ?? null, $status,
                ], self::MONITORING_WIDTHS);
                $detailRow = $this->append($detail, $detailRow, [
                    $index + 1, $letter['number'], $subject, $item['id'] ?? null, $item['content'] ?? null,
                    $item['committee'] ?? null, $item['primary'] ?? null, $item['support'] ?? null,
                    $item['responses'] ?? null, $item['timeline'] ?? null, $item['deliverables'] ?? null,
                    $documents, $item['reviews'] ?? null, $item['deadline'] ?? null, $status,
                ], self::DETAIL_WIDTHS);
            }

            $this->group($monitoring, $monitoringStart, $monitoringRow - 1, 'M', ['A', 'B', 'C', 'H'], self::MONITORING_FILL);
            $this->group($detail, $detailStart, $detailRow - 1, 'O', ['A'], $detailFills[$index]);
        }

        $this->statusChoices($monitoring, 'M', $monitoringRow - 1);
        $this->statusChoices($detail, 'O', $detailRow - 1);

        return new Xlsx($book);
    }

    /** @return list<string> */
    private function detailFills(int $letterCount): array
    {
        $fills = array_fill_keys(self::DETAIL_FILLS, true);
        while (count($fills) < $letterCount) {
            $fill = sprintf('%02X%02X%02X', mt_rand(210, 255), mt_rand(210, 255), mt_rand(210, 255));
            $fills[$fill] = true;
        }

        $colors = array_keys($fills);
        shuffle($colors);

        return $colors;
    }

    /**
     * @param  list<string>  $headings
     * @param  list<float>  $widths
     */
    private function setup(Worksheet $sheet, array $headings, array $widths, string $fill, string $freeze): void
    {
        $sheet->setShowGridlines(false)->freezePane($freeze);
        $this->writeRow($sheet, 1, $headings, $widths);
        $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($headings)).'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '1C2936']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'AAB9C6']]],
        ]);
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }
    }

    /** @param list<float> $widths */
    private function append(Worksheet $sheet, int $row, array $values, array $widths): int
    {
        // Preserve cell content beyond Excel's text limit in subsequent rows of the same sheet.
        $columns = array_map(fn ($value): array => is_string($value) && mb_strlen($value) > 16000
            ? mb_str_split($value, 16000) : [$value], $values);
        $parts = max(array_map('count', $columns));
        for ($part = 0; $part < $parts; $part++) {
            $this->writeRow($sheet, $row + $part, array_map(fn (array $chunks) => $chunks[$part] ?? null, $columns), $widths);
        }

        return $row + $parts;
    }

    /** @param list<float> $widths */
    private function writeRow(Worksheet $sheet, int $row, array $values, array $widths): void
    {
        $lines = 1;
        foreach ($values as $index => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $cell = Coordinate::stringFromColumnIndex($index + 1).$row;
            if ($value instanceof DateTimeInterface) {
                $sheet->setCellValueExplicit($cell, Date::dateTimeToExcel($value), DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            } elseif (is_string($value)) {
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                $lines = max($lines, $this->wrappedLines($value, $widths[$index]));
            } else {
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
            }
        }

        $sheet->getRowDimension($row)->setRowHeight(min(409, $lines * self::LINE_HEIGHT + 2));
        $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex(count($values)).$row)
            ->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
    }

    private function wrappedLines(string $value, float $width): int
    {
        $capacity = max(2, (int) floor($width - 1));
        // Measure non-ASCII glyphs by display width while leaving the cell value intact.
        $text = preg_replace_callback(
            '/[^\x00-\x7F]+/u',
            fn (array $match): string => str_repeat('x', mb_strwidth($match[0])),
            $value
        ) ?? $value;
        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $text);

        return substr_count(wordwrap($text, $capacity, "\n", true), "\n") + 1;
    }

    /** @param list<string> $mergeColumns */
    private function group(Worksheet $sheet, int $first, int $last, string $endColumn, array $mergeColumns, string $fill): void
    {
        if ($last > $first) {
            foreach ($mergeColumns as $column) {
                $range = $column.$first.':'.$column.$last;
                $sheet->mergeCells($range);
                $sheet->getStyle($range)->getAlignment()
                    ->setVertical($column === 'A' ? Alignment::VERTICAL_TOP : Alignment::VERTICAL_CENTER);
            }
        }
        $sheet->getStyle('A'.$first)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A'.$first.':'.$endColumn.$last)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fill);
        $sheet->getStyle('A'.$last.':'.$endColumn.$last)->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('AAB9C6');
    }

    private function statusChoices(Worksheet $sheet, string $column, int $last): void
    {
        if ($last < 2) {
            return;
        }
        $range = $column.'2:'.$column.$last;
        $validation = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)
            ->setShowDropDown(true)->setFormula1('"'.implode(',', SnpMonitoringData::STATUSES).'"');
        $sheet->setDataValidation($range, $validation);
    }
}
