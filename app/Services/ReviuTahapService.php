<?php

namespace App\Services;

use App\Enums\ReviuStatus;
use App\Enums\SuratStatus;
use App\Enums\TahapProses;
use App\Models\DjsnButir;
use App\Models\DjsnReview;
use App\Models\LogActivity;
use App\Models\SnpButir;
use App\Models\SnpReview;
use App\Models\SuratPutaran;
use App\Models\SuratTahap;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

class ReviuTahapService
{
    public function __construct(private IsianUnitTahapService $inputs) {}

    public function label(SuratTahap $stage, SnpButir|DjsnButir|null $butir = null): string
    {
        $number = $butir === null ? $stage->nomor_putaran : $this->inputs->roundNumber($butir, $stage);

        return $stage->tahap_proses->label().($stage->tahap_proses === TahapProses::TindakLanjut ? ' Putaran '.($number ?? '?') : '');
    }

    /** The official sources are the frozen copies, never the latest unit inputs. */
    public function hasVerifiedCompilation(SnpReview|DjsnReview $review): bool
    {
        $review->loadMissing('kompilasiPutaran');
        $reader = app(KompilasiBahanReader::class);

        return $review->kompilasiPutaran !== null && $reader->verified($review->kompilasiPutaran)
            && $reader->matchesReview($review->kompilasiPutaran, $review);
    }

    public function canReview(User $user, SnpReview|DjsnReview $review): bool
    {
        $permission = 'canReview'.ucfirst($this->inputs->module($review)).'ByKomite';
        if (! $user->{$permission}($review->komite_id) || $review->status !== ReviuStatus::BelumDitanggapi->value
            || ! $this->hasVerifiedCompilation($review)) {
            return false;
        }
        $stage = $review->tahapProses;
        $butir = $review->butir;
        if ($stage === null || $butir === null) {
            return false;
        }
        if ($this->inputs->usesButirWorkflow($butir)) {
            return ! $this->inputs->isClosed($butir) && $this->inputs->stageIsCurrent($butir, $stage);
        }
        $record = $butir->record;
        $record->loadMissing('putaran');
        $round = $record->putaran->firstWhere('id', $stage->putaran_asal_id);

        return ! $record->isWorkflowClosed() && $record->status !== 'tuntas'
            && (int) $record->tahap_aktif_id === (int) $stage->id && $stage->archived_at === null
            && $round !== null && $round->archived_at === null
            && ($round->isLegacy() ? $record->putaran_aktif_id === null : (int) $record->putaran_aktif_id === (int) $round->id);
    }

    /** Called under the letter lock by the shared history model guard. */
    public function prepareForSave(SnpReview|DjsnReview $review, object $record): void
    {
        if ($review->exists) {
            $stored = $review->newQuery()->lockForUpdate()->findOrFail($review->id);
            foreach (['tahap_id', 'putaran_id', 'kompilasi_id', 'tahap_review', 'putaran_tl', 'id_butir_snp', 'id_butir_djsn',
                'komite_id', 'id_tanggapan', 'id_tindak_lanjut', 'created_by', 'created_at'] as $field) {
                if ($review->isDirty($field) && $review->getAttribute($field) != $stored->getAttribute($field)) {
                    throw new LogicException('Identitas, komite, dan sumber reviu resmi tidak boleh diganti.');
                }
            }
            if ($stored->status !== ReviuStatus::BelumDitanggapi->value) {
                throw new LogicException('Keputusan reviu yang sudah disimpan terkunci sebagai riwayat.');
            }
        }
        if ($review->status !== ReviuStatus::BelumDitanggapi->value && (! $review->exists || ! $review->isSavingWorkflowDecision())) {
            throw new LogicException('Keputusan reviu harus disimpan bersamaan dengan transisi tahap surat.');
        }
        $review->unsetRelation('tahapProses')->unsetRelation('kompilasiPutaran');
        $review->setRelation('tahapProses', $review->tahapProses()->lockForUpdate()->first());
        $compilation = $review->kompilasiPutaran()->lockForUpdate()->first();
        if ($compilation !== null) {
            $compilation->setRelation('bahan', $compilation->bahan()->lockForUpdate()->get());
        }
        $review->setRelation('kompilasiPutaran', $compilation);
        $stage = $review->tahapProses;
        $round = $stage?->putaranAsal()->lockForUpdate()->first();
        $butir = $review->butir;
        $scoped = $butir !== null && $this->inputs->usesButirWorkflow($butir);
        $current = $scoped
            ? $stage !== null && ! $this->inputs->isClosed($butir) && $this->inputs->stageIsCurrent($butir, $stage)
            : (int) $record->tahap_aktif_id === (int) $stage?->id && $stage?->archived_at === null
                && $round?->archived_at === null && ($round?->isLegacy() ? $record->putaran_aktif_id === null : (int) $record->putaran_aktif_id === (int) $round?->id)
                && $record->closed_at === null && $record->status !== 'tuntas';
        if (! $this->hasVerifiedCompilation($review) || $round === null || ! $current) {
            throw new LogicException('Reviu harus menggunakan kompilasi terverifikasi pada tahap aktif surat yang masih terbuka.');
        }
        if (! $review->exists && $review->newQuery()->where('tahap_id', $stage->id)
            ->where('id_butir_'.$this->inputs->module($review), $review->{'id_butir_'.$this->inputs->module($review)})
            ->lockForUpdate()->first(['id']) !== null) {
            throw new LogicException('Reviu pada butir dan tahap ini sudah tersedia.');
        }
    }

    /** @param array<string, mixed> $data */
    public function review(SnpReview|DjsnReview $review, User $user, array $data, Request $request): ?SuratPutaran
    {
        abort_unless(IsianUnitTahapService::enabled($review->getConnectionName()), 404);
        $permission = 'canReview'.ucfirst($this->inputs->module($review)).'ByKomite';
        abort_unless($user->{$permission}($review->komite_id), 403);
        $files = [];
        try {
            return $review->getConnection()->transaction(function () use ($review, $user, $data, $request, &$files): ?SuratPutaran {
                $butir = $review->butir;
                abort_unless($butir !== null, 422, 'Butir tidak tersedia.');
                $this->inputs->lockButir($butir);
                $review = $review->newQuery()->lockForUpdate()->findOrFail($review->id);
                $review->setRelation('butir', $butir);
                $review->setRelation('tahapProses', $butir->record->tahapanProses->firstWhere('id', $review->tahap_id));
                $compilation = $review->kompilasiPutaran()->lockForUpdate()->first();
                if ($compilation !== null) {
                    $compilation->setRelation('bahan', $compilation->bahan()->lockForUpdate()->get());
                }
                $review->setRelation('kompilasiPutaran', $compilation);
                abort_unless($this->canReview($user, $review), 422, 'Reviu sudah diputuskan, tahap terkunci, atau salinan kompilasi perlu rekonsiliasi.');
                app(SuratTanggalService::class)->validateReview($review, $data);
                $status = ReviuStatus::from($data['status']);
                $stage = $review->tahapProses;
                $round = $butir->record->putaran->firstWhere('id', $stage->putaran_asal_id);
                $scoped = $this->inputs->usesButirWorkflow($butir);
                $old = ['review' => $review->getRawOriginal(), 'record' => $butir->record->getRawOriginal(), 'tahap' => $stage->toArray(),
                    ...($scoped ? ['butir' => $butir->getRawOriginal()] : []),
                ];
                if ($status !== ReviuStatus::BelumDitanggapi && (! $scoped || $stage->butir_snp_id)) {
                    if (! $scoped || ! $round->isLegacy()) {
                        app(SuratPutaranPenugasan::class)->capture($round, $scoped ? $butir : null);
                    }
                    if ($stage->penugasan_unit === null) {
                        $assignments = $scoped && $round->isLegacy()
                            ? [$butir->id_butir_snp => app(SuratPutaranPenugasan::class)->units($butir->butirPics)->all()]
                            : $round->penugasan_unit;
                        $stage->forceFill(['penugasan_unit' => $assignments])->save();
                    }
                }
                $review->fill([
                    'hasil_review' => app(SnpButirContent::class)->normalize($data['hasil_review'], $butir->record->id, $this->inputs->module($review), 'hasil_review', 'Hasil reviu'),
                    'deliverables' => $data['deliverables'] ?? null, 'status' => $status->value, 'updated_by' => $user->id,
                ]);
                if ($review instanceof SnpReview && isset($data['nomor_surat_direksi'])) {
                    $review->nomor_surat_direksi = $data['nomor_surat_direksi'];
                }
                if ($review instanceof SnpReview && isset($data['tanggal_reviu'])) {
                    $review->tanggal_reviu = $data['tanggal_reviu'];
                }
                foreach ($this->inputs->module($review) === 'snp' ? ['dokumen', 'dokumen_memo'] : ['dokumen'] as $field) {
                    if ($request->hasFile($field)) {
                        $review->{$field} = $request->file($field)->store('dokumen/reviu-'.$this->inputs->module($review), 'public');
                        abort_unless($review->{$field}, 422, 'Dokumen reviu gagal disimpan.');
                        $files[] = $review->{$field};
                    }
                }
                $review->saveWorkflowDecision();

                return DB::connection('mysql')->transaction(function () use ($review, $user, $data, $request, $stage, $round, $old, $scoped): ?SuratPutaran {
                    app(SuratTanggalService::class)->decideProposal($review, $user, $data);
                    $next = null;
                    if ($review->status === ReviuStatus::TindakLanjutBelumSesuai->value) {
                        $next = $scoped ? app(SnpButirWorkflow::class)->openFollowUp($review, $stage, $user, $data)
                            : $this->openFollowUp($review, $stage, $round, $user, $data);
                    } elseif ($scoped && SnpButirWorkflow::terminal($review->status)) {
                        app(SnpButirWorkflow::class)->close($review, $user);
                    } elseif (SuratStatus::tryFrom($review->status)?->isClosed()) {
                        $review->butir->record->forceFill([
                            'status' => $review->status, 'closed_at' => now(), 'closed_by' => $user->id,
                            'closed_review_id' => $review->id, 'closed_putaran_id' => $round->id, 'updated_by' => $user->id,
                        ])->save();
                    }
                    $this->log($review, $user, $request, $old, $next);

                    return $next;
                });
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($files);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    private function openFollowUp(SnpReview|DjsnReview $review, SuratTahap $stage, SuratPutaran $round, User $user, array $data): SuratPutaran
    {
        $record = $review->butir->record;
        $stages = $record->tahapanProses()->lockForUpdate()->get();
        abort_if($stages->contains(fn ($row): bool => $row->nomor_putaran === null || $row->status_pemetaan !== 'terpetakan'), 422, 'Rekonsiliasi riwayat tahap diperlukan sebelum membuka putaran berikutnya.');
        $number = ((int) $stages->where('tahap_proses', TahapProses::TindakLanjut)->max('nomor_putaran')) + 1;
        $stage->forceFill(['archived_at' => now()])->save();
        $record->forceFill(['status' => SuratStatus::TindakLanjutBelumSesuai->value, 'updated_by' => $user->id])->save();
        $rounds = app(SuratPutaranService::class);
        if (! $round->isLegacy()) {
            $rounds->arsipkan($round, $user->id);
        }
        $nextRound = $rounds->buka($record, $user->id, $data['nomor_surat_direksi'] ?? null);
        app(SuratPutaranPenugasan::class)->capture($nextRound);
        $nextStage = $record->tahapanProses()->create([
            'putaran_asal_id' => $nextRound->id, 'kunci_asal' => 'reviu:'.$review->id,
            'tahap_proses' => TahapProses::TindakLanjut, 'nomor_putaran' => $number,
            'asal_pemetaan' => 'aplikasi', 'status_pemetaan' => 'terpetakan',
            'bukti_pemetaan' => ['review_id' => $review->id, 'kompilasi_id' => $review->kompilasi_id, 'tahap_sebelumnya_id' => $stage->id],
            'penugasan_unit' => $nextRound->penugasan_unit, 'mulai_at' => now(), 'created_by' => $user->id,
        ]);
        app(SuratTanggalService::class)->assignFollowUp($nextStage, $review, $user, $data);
        $record->forceFill(['tahap_aktif_id' => $nextStage->id])->save();

        return $nextRound;
    }

    /** @param array<string, mixed> $old */
    private function log(SnpReview|DjsnReview $review, User $user, Request $request, array $old, ?SuratPutaran $next): void
    {
        $module = $this->inputs->module($review);
        $scoped = $this->inputs->usesButirWorkflow($review->butir);
        $closed = $this->inputs->isClosed($review->butir);
        LogActivity::create([
            'user_id' => $user->id, 'type_code' => $module, 'database_name' => 'sidewas_'.$module,
            'table_name' => 'tb_review', 'record_key' => $review->{'id_butir_'.$module},
            'action' => $next ? 'buka_tahap_tindak_lanjut' : ($closed ? ($scoped ? 'close_butir_tahap' : 'close_surat_tahap') : 'update_review_tahap'),
            'description' => $next ? ($scoped ? 'Reviu membuka putaran Tindak Lanjut untuk butir ini.' : 'Reviu membuka putaran Tindak Lanjut untuk seluruh unit pada surat.')
                : ($closed ? ($scoped ? 'Keputusan akhir butir disimpan.' : 'Keputusan akhir surat disimpan.') : 'Reviu tahap aktif disimpan tanpa membuka putaran.'),
            'old_values' => $old,
            'new_values' => ['review' => $review->getRawOriginal(), 'kompilasi_id' => $review->kompilasi_id,
                'record' => $review->butir->record->getRawOriginal(), 'putaran_baru_id' => $next?->id,
                ...($scoped ? ['butir' => $review->butir->getRawOriginal()] : []),
            ],
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
        ]);
    }
}
