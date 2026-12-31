<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class SnpWorkingDays
{
    public const RESPONSE_DAYS = 14;

    public function initialDeadline(string|CarbonInterface $letterDate): Carbon
    {
        $date = Carbon::parse($letterDate instanceof CarbonInterface ? $letterDate->toDateString() : $letterDate, 'Asia/Jakarta')
            ->startOfDay();
        $nationalHolidays = config('snp_work_calendar.national_holidays');
        $collectiveLeave = config('snp_work_calendar.collective_leave');
        $extraHolidays = config('snp_work_calendar.extra_holidays');
        $workingDuringLeave = config('snp_work_calendar.workdays_during_collective_leave');
        $counted = 0;

        while ($counted < self::RESPONSE_DAYS) {
            $date->addDay();
            $nationalDates = $nationalHolidays[$date->year] ?? throw ValidationException::withMessages([
                'tanggal_surat' => 'Kalender kerja tahun '.$date->year.' belum tersedia untuk menghitung tenggat Tanggapan Awal.',
            ]);
            $monthDay = $date->format('m-d');
            $fullDate = $date->toDateString();
            $isCollectiveLeave = in_array($monthDay, $collectiveLeave[$date->year] ?? [], true)
                && ! in_array($fullDate, $workingDuringLeave, true);

            if ($date->isWeekday() && ! in_array($monthDay, $nationalDates, true)
                && ! in_array($fullDate, $extraHolidays, true) && ! $isCollectiveLeave) {
                $counted++;
            }
        }

        return $date;
    }
}
