<?php

namespace App\Console\Commands;

use App\Exports\SnpMonitoringExport;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class BackupSnpMonitoringToDrive extends Command
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const XLSX_MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';

    protected $signature = 'snp:backup-monitoring-drive';

    protected $description = 'Unggah cadangan Excel Monitoring SNP semua tahun ke Google Drive';

    public function handle(SnpMonitoringExport $export): int
    {
        $settings = config('services.snp_monitoring_drive');
        $folderId = (string) $settings['folder_id'];
        $filename = 'monitoring-snp-semua-tahun-'.now(self::TIMEZONE)->startOfHour()->format('Y-m-d-H-i').'.xlsx';

        if (! preg_match('/\A[A-Za-z0-9_-]+\z/', $folderId) || blank($settings['client_id'])
            || blank($settings['client_secret']) || blank($settings['refresh_token'])) {
            return $this->backupFailed($filename, 'Lengkapi ID folder dan otorisasi OAuth Google Drive.');
        }

        $lock = Cache::lock('snp-monitoring-drive-backup', 1800);
        if (! $lock->get()) {
            $this->info('Cadangan Monitoring SNP sedang diproses.');

            return self::SUCCESS;
        }

        try {
            $tokenResponse = Http::asForm()->withoutRedirecting()->connectTimeout(10)->timeout(30)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'refresh_token',
                    'client_id' => $settings['client_id'],
                    'client_secret' => $settings['client_secret'],
                    'refresh_token' => $settings['refresh_token'],
                ]);

            $accessToken = $tokenResponse->json('access_token');
            if (! $tokenResponse->successful() || ! is_string($accessToken) || $accessToken === '') {
                return $this->backupFailed($filename, 'Otorisasi Google Drive gagal (HTTP '.$tokenResponse->status().').');
            }

            $drive = Http::withToken($accessToken)->acceptJson()->withoutRedirecting()
                ->connectTimeout(10)->timeout(120);

            if ($this->backupExists($drive, $folderId, $filename)) {
                $this->info($filename.' sudah tersedia di Google Drive.');

                return self::SUCCESS;
            }

            $fileId = $this->upload($drive, $folderId, $filename, $this->workbookContents($export));

            Log::info('Cadangan Monitoring SNP terunggah.', ['filename' => $filename, 'drive_file_id' => $fileId]);
            $this->info($filename.' berhasil diunggah ke Google Drive.');

            return self::SUCCESS;
        } catch (ConnectionException) {
            return $this->backupFailed($filename, 'Koneksi ke Google Drive gagal.');
        } catch (RequestException $exception) {
            return $this->backupFailed($filename, 'Google Drive menolak permintaan (HTTP '.$exception->response->status().').');
        } catch (UnexpectedValueException $exception) {
            return $this->backupFailed($filename, $exception->getMessage());
        } finally {
            $lock->release();
        }
    }

    private function backupExists(PendingRequest $drive, string $folderId, string $filename): bool
    {
        $query = [
            'q' => "'{$folderId}' in parents and name = '{$filename}' and trashed = false",
            'fields' => 'nextPageToken,files(id)',
        ];

        do {
            $page = $drive->get(self::FILES_URL, $query)->throw();
            if (filled($page->json('files.0.id'))) {
                return true;
            }

            $query['pageToken'] = $page->json('nextPageToken');
        } while (filled($query['pageToken']));

        return false;
    }

    private function workbookContents(SnpMonitoringExport $export): string
    {
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            throw new UnexpectedValueException('Tidak dapat membuka aliran data Excel.');
        }

        try {
            $export->writer(null)->save($stream);
            rewind($stream);
            $contents = stream_get_contents($stream);

            if ($contents === false || $contents === '') {
                throw new UnexpectedValueException('Cadangan Excel tidak berisi data.');
            }

            return $contents;
        } finally {
            fclose($stream);
        }
    }

    private function upload(PendingRequest $drive, string $folderId, string $filename, string $contents): string
    {
        $size = strlen($contents);
        $session = (clone $drive)->withHeaders([
            'X-Upload-Content-Type' => self::XLSX_MIME_TYPE,
            'X-Upload-Content-Length' => (string) $size,
        ])->withQueryParameters([
            'uploadType' => 'resumable',
            'fields' => 'id,name,parents,size',
        ])->post(self::UPLOAD_URL, [
            'name' => $filename,
            'mimeType' => self::XLSX_MIME_TYPE,
            'parents' => [$folderId],
        ])->throw();

        $location = $session->header('Location');
        if (! str_starts_with($location, self::UPLOAD_URL.'?')) {
            throw new UnexpectedValueException('Google Drive tidak mengembalikan alamat sesi unggah yang valid.');
        }

        $response = $drive->withHeader('Content-Length', (string) $size)
            ->withBody($contents, self::XLSX_MIME_TYPE)
            ->put($location)->throw();

        $fileId = $response->json('id');
        if (! is_string($fileId) || $fileId === '' || $response->json('name') !== $filename
            || ! in_array($folderId, (array) $response->json('parents'), true)
            || (int) $response->json('size') !== $size) {
            throw new UnexpectedValueException('Google Drive belum mengonfirmasi isi dan lokasi cadangan.');
        }

        return $fileId;
    }

    private function backupFailed(string $filename, string $message): int
    {
        Log::error('Cadangan Monitoring SNP gagal.', ['filename' => $filename, 'reason' => $message]);
        $this->error($message);

        return self::FAILURE;
    }
}
