<?php

namespace App\Services;

use App\Models\DeleteRequest;
use App\Models\LogActivity;
use App\Models\SnpRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class SnpPerekamanService
{
    public function __construct(
        private SnpLetterNumber $letterNumber,
        private SnpWorkingDays $workingDays,
        private SnpPerekamanNotifications $notifications,
    ) {}

    public function create(Request $request, User $user): SnpRecord
    {
        $validated = $request->validate([
            'nomor_surat' => ['required', 'string', 'max:255'],
            'tanggal_surat' => ['required', 'date'],
            'periode_dewas' => ['nullable', Rule::in(array_keys(SnpRecord::PERIODE_DEWAS))],
            'perihal_surat' => ['required', 'string'],
            'cluster_id' => ['required', 'integer', new ClusterSelection('snp')],
            'sub_cluster_id' => ['required', 'integer', new ClusterSelection('snp')],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
            'dokumen_memo' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:5120'],
            'kirim_notifikasi' => ['sometimes', 'boolean'],
            ...($request->boolean('kirim_notifikasi') ? [
                'penerima_notifikasi' => ['required', 'array', 'list', 'min:1'],
                'penerima_notifikasi.*' => ['required', 'string', 'email:rfc', 'max:254'],
            ] : []),
        ], [], [
            'penerima_notifikasi' => 'penerima email',
            'penerima_notifikasi.*' => 'alamat penerima email',
        ]);

        $validated['nomor_surat'] = trim($validated['nomor_surat']);
        $deadline = $this->workingDays->initialDeadline($validated['tanggal_surat']);
        $recipients = collect($validated['penerima_notifikasi'] ?? [])
            ->unique(fn (string $email): string => strtolower($email))->values()->all();
        $files = [];

        try {
            return $this->letterNumber->save($validated['nomor_surat'], function () use ($request, $user, $validated, $deadline, $recipients, &$files): SnpRecord {
                foreach (['dokumen' => 'dokumen/record-snp', 'dokumen_memo' => 'dokumen/memo-snp'] as $field => $directory) {
                    if ($request->hasFile($field)) {
                        $path = $request->file($field)->store($directory, 'public');
                        if ($path === false) {
                            throw new RuntimeException('Dokumen SNP tidak dapat disimpan.');
                        }
                        $files[$field] = $path;
                    }
                }

                $record = SnpRecord::create([
                    'cluster_id' => $validated['cluster_id'],
                    'sub_cluster_id' => $validated['sub_cluster_id'],
                    'nomor_surat' => $validated['nomor_surat'],
                    'tanggal_surat' => $validated['tanggal_surat'],
                    'tenggat_tanggapan_awal' => $deadline,
                    ...(! IsianUnitTahapService::enabled('snp') ? ['jth_tempo' => $deadline] : []),
                    ...Arr::only($validated, ['periode_dewas']),
                    'perihal_surat' => $validated['perihal_surat'],
                    'dokumen' => $files['dokumen'] ?? null,
                    'dokumen_memo' => $files['dokumen_memo'] ?? null,
                    'status' => 'draft',
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
                $this->notifications->recordRecipients($record, $recipients);

                LogActivity::create([
                    'user_id' => $user->id,
                    'type_code' => 'snp',
                    'database_name' => 'sidewas_snp',
                    'table_name' => 'tb_record',
                    'record_key' => $record->id_snp,
                    'action' => 'create',
                    'description' => 'User membuat perekaman surat SNP Dewas.',
                    'old_values' => null,
                    'new_values' => $record->toArray(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                return $record;
            }, conflictStatus: 409);
        } catch (Throwable $error) {
            if ($files !== []) {
                Storage::disk('public')->delete(array_values($files));
            }

            throw $error;
        }
    }

    public function requestUpdate(SnpRecord $record, User $user, Request $request, array $payload): ?DeleteRequest
    {
        return $this->queue($record, $user, $request, edit: $payload);
    }

    public function requestDelete(SnpRecord $record, User $user, Request $request, ?string $reason): ?DeleteRequest
    {
        return $this->queue($record, $user, $request, reason: $reason);
    }

    public function validateClusterChange(SnpRecord $record, array $fields): void
    {
        $clusterFields = array_intersect_key($fields, ['cluster_id' => true, 'sub_cluster_id' => true]);
        if ($clusterFields === []) {
            return;
        }

        validator(array_replace($record->only(['cluster_id', 'sub_cluster_id']), $clusterFields), [
            'cluster_id' => ['required', 'integer', new ClusterSelection('snp', $record)],
            'sub_cluster_id' => ['required', 'integer', new ClusterSelection('snp', $record)],
        ])->validate();
    }

    public function hasPendingRequest(SnpRecord $record): bool
    {
        return DeleteRequest::query()
            ->where('type_code', 'snp')
            ->where('table_name', 'tb_record')
            ->where('record_key', $record->id_snp)
            ->whereIn('status', ['pending_admin_verification', 'pending_super_admin_approval'])
            ->exists();
    }

    private function queue(
        SnpRecord $record,
        User $user,
        Request $request,
        ?array $edit = null,
        ?string $reason = null,
    ): ?DeleteRequest {
        return $record->getConnection()->transaction(function () use ($record, $user, $request, $edit, $reason): ?DeleteRequest {
            $record = $record->lockForWorkflowMutation();
            $updating = $edit !== null;

            if ($this->hasPendingRequest($record)) {
                return null;
            }
            if ($updating) {
                $this->validateClusterChange($record, $edit['record'] ?? []);
            }

            $status = $user->isSnpModerator() ? 'pending_admin_verification' : 'pending_super_admin_approval';
            $requestReason = $updating
                ? json_encode(['action' => 'update_snp_perekaman', 'payload' => $edit], JSON_THROW_ON_ERROR)
                : $reason;
            $submission = new DeleteRequest;

            return $submission->getConnection()->transaction(function () use ($submission, $record, $user, $request, $updating, $edit, $status, $requestReason): DeleteRequest {
                $submission->fill([
                    'type_code' => 'snp',
                    'database_name' => 'sidewas_snp',
                    'table_name' => 'tb_record',
                    'record_key' => $record->id_snp,
                    'record_label' => $record->id_snp.' - '.$record->nomor_surat,
                    'reason' => $requestReason,
                    'requested_by' => $user->id,
                    'status' => $status,
                    'requested_at' => now(),
                ])->save();

                LogActivity::create([
                    'user_id' => $user->id,
                    'type_code' => 'snp',
                    'database_name' => 'sidewas_snp',
                    'table_name' => 'tb_record',
                    'record_key' => $record->id_snp,
                    'action' => $updating ? 'request_update' : 'request_delete',
                    'description' => $updating ? 'User mengajukan edit perekaman SNP.' : 'User mengajukan penghapusan perekaman SNP.',
                    'old_values' => $updating ? $record->load(['butirSnp.butirPics'])->toArray() : $record->toArray(),
                    'new_values' => $updating ? ['status_request' => $status, 'payload' => $edit] : ['status_request' => $status],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                return $submission;
            });
        });
    }
}
