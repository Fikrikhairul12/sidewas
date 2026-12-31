<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Models\LogActivity;
use App\Models\SnpReview;
use App\Models\SuratPutaran;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SnpReviewCorrection
{
    public function __construct(
        private SnpButirWorkflow $workflow,
        private IsianUnitTahapService $inputs,
        private ReviuTahapService $reviewStages,
        private SuratTanggalService $dates,
    ) {}

    public function canCorrect(User $user, SnpReview $review): bool
    {
        return $user->isSuperAdmin() && SnpButirWorkflow::enabled() && $review->butir?->record !== null
            && $review->status !== ReviuStatus::BelumDitanggapi->value;
    }

    public function canChangeStatus(SnpReview $review): bool
    {
        $butir = $review->butir;
        $stage = $review->tahapProses;
        if ($stage === null || $butir?->record === null || ! $this->workflow->matches($butir, $stage)
            || ! $this->reviewStages->hasVerifiedCompilation($review)) {
            return false;
        }

        return match (ReviuStatus::tryFrom($review->status ?? '')) {
            ReviuStatus::TindakLanjutBelumSesuai => $this->workflow->cancellableFollowUp($review) !== null,
            ReviuStatus::TindakLanjutSesuai, ReviuStatus::TidakDapatDitindaklanjuti => (int) $butir->closed_review_id === (int) $review->id
                && $this->inputs->stageIsCurrent($butir, $stage),
            default => false,
        };
    }

    public function version(SnpReview $review): string
    {
        return hash('sha256', json_encode($review->getRawOriginal(), JSON_THROW_ON_ERROR));
    }

    /** @param  array<string, mixed>  $data */
    public function correct(SnpReview $review, User $user, array $data, Request $request): ?SuratPutaran
    {
        abort_unless($user->isSuperAdmin(), 403);
        abort_unless(SnpButirWorkflow::enabled(), 404);

        $files = [];
        try {
            return $review->getConnection()->transaction(function () use ($review, $user, $data, $request, &$files): ?SuratPutaran {
                $butir = $review->butir;
                abort_unless($butir !== null && $butir->record !== null, 422, 'Butir SNP untuk reviu ini tidak tersedia.');
                $this->inputs->lockButir($butir);
                $review = $butir->reviews->findOrFail($review->id);
                $review->setRelation('butir', $butir);

                if (! hash_equals($this->version($review), $data['versi_reviu'])) {
                    throw ValidationException::withMessages(['status' => 'Reviu sudah berubah. Buka kembali Edit Reviu untuk melihat versi terbaru.']);
                }
                abort_unless($review->status !== ReviuStatus::BelumDitanggapi->value, 422, 'Isi reviu melalui formulir Detail / Reviu.');

                $status = $data['status'] ?? $review->status;
                $statusChanged = $status !== $review->status;
                if ($statusChanged && ! $this->canChangeStatus($review)) {
                    throw ValidationException::withMessages(['status' => 'Status reviu terkunci karena putaran sudah berlanjut atau bahan reviu perlu diperiksa.']);
                }

                $wasClosed = SnpButirWorkflow::terminal($review->status);
                $willClose = SnpButirWorkflow::terminal($status);
                $old = [
                    'review' => $review->getRawOriginal(),
                    'butir' => $butir->getRawOriginal(),
                    'record' => $butir->record->getRawOriginal(),
                ];
                $data = $review->withCompilationLetterNumber($data);
                $changes = Arr::only($data, [...SnpReview::LETTER_FIELDS, 'deliverables', 'nomor_surat_direksi']);
                if (array_key_exists('hasil_review', $data) && ($data['hasil_review'] ?? '') !== trim($review->hasil_review ?? '')) {
                    validator($data, ['hasil_review' => ['required']])->validate();
                    $changes['hasil_review'] = app(SnpButirContent::class)->normalize(
                        $data['hasil_review'], $butir->record->id, 'snp', 'hasil_review', 'Hasil reviu',
                    );
                }
                if ($willClose) {
                    $letterDate = $data['tanggal_surat_reviu'] ?? null;
                    $originalLetterDate = $review->tanggal_surat_reviu?->toDateString();
                    $originalReviewDate = $review->tanggal_reviu?->toDateString();
                    $displayDate = $originalLetterDate ?? $originalReviewDate;
                    if ($originalLetterDate === null && $letterDate === $originalReviewDate && ! $statusChanged) {
                        unset($changes['tanggal_surat_reviu']);
                    }
                    if ($statusChanged || isset($data['tanggal_reviu']) || ($letterDate !== null && $letterDate !== $displayDate)) {
                        $date = $data['tanggal_reviu'] ?? $letterDate;
                        validator(['tanggal_reviu' => $date], ['tanggal_reviu' => ['required', 'date_format:Y-m-d']], [], [
                            'tanggal_reviu' => 'Tanggal Surat Reviu',
                        ])->validate();
                        $changes['tanggal_reviu'] = $date;
                    }
                }
                if ($statusChanged) {
                    $this->dates->validateReview($review, $data);
                    $changes['status'] = $status;
                    if (! $willClose) {
                        $changes['tanggal_reviu'] = null;
                    }
                }
                $changes += $this->attachments($data, $files);

                $cancelled = $statusChanged && $review->status === ReviuStatus::TindakLanjutBelumSesuai->value
                    ? $this->workflow->cancelFollowUp($review, $user) : null;
                if ($statusChanged && $wasClosed && ! $willClose) {
                    $this->workflow->reopenAfterCorrection($butir, $user);
                }

                $review->fill($changes);
                if ($review->isClean()) {
                    return null;
                }

                // This correction route keeps a separate audit of edits to a saved review.
                $review->updated_by = $user->id;
                $review->newQuery()->whereKey($review->id)->update($review->getDirty());
                $review->refresh()->setRelation('butir', $butir);
                $nextRound = null;
                if ($statusChanged && $status === ReviuStatus::TindakLanjutBelumSesuai->value) {
                    $nextRound = $this->workflow->openFollowUp($review, $review->tahapProses, $user, $data);
                } elseif ($statusChanged && ! $wasClosed && $willClose) {
                    $this->workflow->close($review, $user);
                }

                LogActivity::create([
                    'user_id' => $user->id,
                    'type_code' => 'snp',
                    'database_name' => 'sidewas_snp',
                    'table_name' => 'tb_review',
                    'record_key' => $review->id_butir_snp,
                    'action' => 'koreksi_keputusan_reviu',
                    'description' => 'Super Admin mengoreksi reviu SNP.',
                    'old_values' => $old,
                    'new_values' => [
                        'review' => $review->getRawOriginal(),
                        'butir' => $butir->getRawOriginal(),
                        'record' => $butir->record->getRawOriginal(),
                        'tahap_dibatalkan_id' => $cancelled?->id,
                        'putaran_dibuka_id' => $nextRound?->id,
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                return $nextRound;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($files);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $files
     * @return array<string, ?string>
     */
    private function attachments(array $data, array &$files): array
    {
        $changes = [];
        foreach (['dokumen', 'dokumen_memo'] as $field) {
            if (isset($data[$field])) {
                $path = $data[$field]->store('dokumen/reviu-snp', 'public');
                abort_unless($path, 422, 'Dokumen reviu gagal disimpan.');
                $files[] = $changes[$field] = $path;
            } elseif ($data['lepas_'.$field] ?? false) {
                $changes[$field] = null;
            }
        }

        return $changes;
    }
}
