<?php

namespace App\Console\Commands;

use App\Exports\SnpMonitoringExport;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;
use UnexpectedValueException;

class BackupSnpMonitoringToDrive extends Command
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const XLSX_MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';

    private const RETRY_DELAYS_MS = [1000, 3000];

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

        $stage = 'oauth_token';

        try {
            $tokenRequest = Http::asForm()->withoutRedirecting()->connectTimeout(10)->timeout(30);
            $tokenResponse = $this->withRetries($tokenRequest)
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

            $stage = 'check_existing_file';
            if ($this->backupExists($drive, $folderId, $filename)) {
                $this->info($filename.' sudah tersedia di Google Drive.');

                return self::SUCCESS;
            }

            $stage = 'upload';
            $fileId = $this->upload($drive, $folderId, $filename, $this->workbookContents($export));

            Log::info('Cadangan Monitoring SNP terunggah.', ['filename' => $filename, 'drive_file_id' => $fileId]);
            $this->info($filename.' berhasil diunggah ke Google Drive.');

            return self::SUCCESS;
        } catch (ConnectionException $exception) {
            preg_match('/\bcURL error (\d+)\b/i', $exception->getMessage(), $error);

            return $this->backupFailed($filename, 'Koneksi ke Google Drive gagal.', [
                'stage' => $stage,
                'curl_errno' => isset($error[1]) ? (int) $error[1] : null,
            ]);
        } catch (RequestException $exception) {
            return $this->backupFailed($filename, 'Google Drive menolak permintaan (HTTP '.$exception->response->status().').', [
                'stage' => $stage,
            ]);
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

        $lookup = $this->withRetries(clone $drive);
        do {
            $page = $lookup->get(self::FILES_URL, $query)->throw();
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
        $session = $this->withRetries(clone $drive)->withHeaders([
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

        $response = $this->transferWorkbook($drive, $location, $contents);

        $fileId = $response->json('id');
        if (! $response->successful() || ! is_string($fileId) || $fileId === '' || $response->json('name') !== $filename
            || ! in_array($folderId, (array) $response->json('parents'), true)
            || (int) $response->json('size') !== $size) {
            throw new UnexpectedValueException('Google Drive belum mengonfirmasi isi dan lokasi cadangan.');
        }

        return $fileId;
    }

    private function transferWorkbook(PendingRequest $drive, string $location, string $contents): Response
    {
        $size = strlen($contents);
        $lastByte = $size - 1;
        $offset = 0;

        foreach ([...self::RETRY_DELAYS_MS, null] as $retryDelay) {
            $remaining = substr($contents, $offset);

            try {
                $response = (clone $drive)->withHeaders([
                    'Content-Length' => (string) strlen($remaining),
                    'Content-Range' => "bytes {$offset}-{$lastByte}/{$size}",
                ])->withBody($remaining, self::XLSX_MIME_TYPE)->put($location)->throw();
            } catch (ConnectionException|RequestException $exception) {
                if (! $this->isTemporaryFailure($exception)) {
                    throw $exception;
                }

                if ($retryDelay !== null) {
                    Sleep::for($retryDelay)->milliseconds();
                }

                $response = $this->withRetries(clone $drive)->withHeaders([
                    'Content-Length' => '0',
                    'Content-Range' => "bytes */{$size}",
                ])->withBody('', self::XLSX_MIME_TYPE)->put($location)->throw();

                if ($retryDelay === null && $response->status() === 308) {
                    throw $exception;
                }
            }

            if ($response->status() !== 308) {
                return $response;
            }

            $offset = $this->receivedBytes($response->header('Range'), $size);
        }

        throw new UnexpectedValueException('Google Drive belum mengonfirmasi isi dan lokasi cadangan.');
    }

    private function receivedBytes(string $range, int $size): int
    {
        if ($range === '') {
            return 0;
        }

        if (! preg_match('/\Abytes=0-(\d+)\z/', $range, $matches) || (int) $matches[1] >= $size - 1) {
            throw new UnexpectedValueException('Rentang unggahan dari Google Drive tidak valid.');
        }

        return (int) $matches[1] + 1;
    }

    private function withRetries(PendingRequest $request): PendingRequest
    {
        return $request->retry(self::RETRY_DELAYS_MS, when: $this->isTemporaryFailure(...), throw: false);
    }

    private function isTemporaryFailure(?Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException && $exception->response->serverError());
    }

    /** @param array{stage?: string, curl_errno?: int|null} $context */
    private function backupFailed(string $filename, string $message, array $context = []): int
    {
        Log::error('Cadangan Monitoring SNP gagal.', ['filename' => $filename, 'reason' => $message] + $context);
        $this->error($message);

        return self::FAILURE;
    }
}
