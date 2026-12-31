<?php

namespace App\Services;

use App\Mail\SnpPerekamanNotice;
use App\Models\SnpRecord;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SnpPerekamanNotifications
{
    private const RETRYABLE = ['pending', 'failed'];

    /** @param list<string> $emails */
    public function recordRecipients(SnpRecord $record, array $emails): void
    {
        if ($emails === []) {
            return;
        }

        $now = now();
        $this->recipients($record)->insert(array_map(fn (string $email): array => [
            'record_id' => $record->id, 'email' => $email, 'created_at' => $now, 'updated_at' => $now,
        ], $emails));
    }

    /** @return list<array{email: string, status: string, label: string, retryable: bool}> */
    public function send(SnpRecord $record): array
    {
        $recipients = $this->recipients($record);
        $pending = (clone $recipients)->whereIn('status', self::RETRYABLE);
        foreach ($pending->orderBy('id')->get() as $recipient) {
            $entry = (clone $recipients)->where('id', $recipient->id);
            if ((clone $entry)->whereIn('status', self::RETRYABLE)->update(['status' => 'sending', 'updated_at' => now()]) !== 1) {
                continue;
            }

            try {
                Mail::mailer('smtp')->to($recipient->email)->send(new SnpPerekamanNotice($record));
                $status = 'sent';
            } catch (Throwable $exception) {
                report($exception);
                $status = 'failed';
            }

            $entry->update(['status' => $status, 'updated_at' => now()]);
        }

        return $recipients->orderBy('id')->get()->map($this->present(...))->all();
    }

    /** @param Collection<int, SnpRecord> $records */
    public function historyFor(User $user, Collection $records): Collection
    {
        if (! $user->canCreateSnpPerekaman()) {
            return collect();
        }

        $owned = $user->isSuperAdmin() ? $records : $records->where('created_by', $user->id);
        if ($owned->isEmpty()) {
            return collect();
        }

        return $owned->first()->getConnection()->table('tb_notifikasi_perekaman')
            ->whereIn('record_id', $owned->pluck('id'))->orderBy('id')->get()
            ->groupBy('record_id')->map(fn (Collection $rows): array => $rows->map($this->present(...))->all());
    }

    /** @return array{email: string, status: string, label: string, retryable: bool} */
    private function present(object $row): array
    {
        return [
            'email' => $row->email,
            'status' => $row->status,
            'label' => match ($row->status) {
                'sent' => 'Terkirim',
                'failed' => 'Gagal',
                'sending' => 'Sedang dikirim',
                default => 'Menunggu pengiriman',
            },
            'retryable' => in_array($row->status, self::RETRYABLE, true),
        ];
    }

    private function recipients(SnpRecord $record): Builder
    {
        return $record->getConnection()->table('tb_notifikasi_perekaman')->where('record_id', $record->id);
    }
}
