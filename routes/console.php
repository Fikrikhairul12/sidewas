<?php

use App\Console\Commands\BackupSnpMonitoringToDrive;
use App\Services\SnpPermanentDeletion;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('snp:selesaikan-penghapusan', function (SnpPermanentDeletion $deletion): int {
    return $deletion->retryPending() === 0 ? 0 : 1;
})->purpose('Selesaikan pembersihan data dan lampiran surat SNP yang sudah dihapus.');

Schedule::command('snp:selesaikan-penghapusan')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('visits:sync-status')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('employees:sync-sidewas')->hourly()->withoutOverlapping();
Schedule::command('workflow:sync-status')->dailyAt('00:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::call(fn (): bool => Artisan::call(BackupSnpMonitoringToDrive::class) === Command::SUCCESS)
    ->name('snp:backup-monitoring-drive')
    ->dailyAt('01:00')
    ->timezone(BackupSnpMonitoringToDrive::TIMEZONE)
    ->when(fn (): bool => filled(config('services.snp_monitoring_drive.folder_id')));
