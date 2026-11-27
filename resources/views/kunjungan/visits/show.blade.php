<x-kunjungan.layout :title="$visit->visit_number">
    <x-page-header :eyebrow="$visit->visit_number" :title="$visit->title">
        <x-slot:actions>
            @can('update', $visit)
                <a class="btn btn-light" href="{{ route('kunjungan.visits.edit', $visit) }}">Edit Rencana</a>
                @if ($visit->status === \App\Enums\VisitStatus::REJECTED)
                    <form method="POST" action="{{ route('kunjungan.visits.resubmit', $visit) }}" data-confirm="Ajukan kembali rencana ini kepada moderator?">
                        @csrf
                        <button class="btn btn-primary" type="submit">Ajukan Kembali</button>
                    </form>
                @endif
            @endcan
            @can('approve', $visit)
                <button class="btn btn-success" type="button" data-dialog-open="approve-modal" aria-haspopup="dialog">Setujui</button>
                <button class="btn btn-danger" type="button" data-dialog-open="reject-modal" aria-haspopup="dialog">Tolak</button>
            @endcan
            @can('finish', $visit)
                <form method="POST" action="{{ route('kunjungan.visits.finish', $visit) }}" data-confirm="Pastikan kunjungan benar-benar telah selesai dilaksanakan.">
                    @csrf
                    <button class="btn btn-success" type="submit">Tandai Kunjungan Selesai</button>
                </form>
            @endcan
            @can('cancel', $visit)
                <button class="btn btn-danger" type="button" data-dialog-open="cancel-modal" aria-haspopup="dialog">Batalkan</button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="detail-grid">
        <div class="stack">
            <section class="card section-card">
                <div class="section-heading">
                    <h2>Informasi Kunjungan</h2>
                    <div class="status-group"><x-status-badge :status="$visit->status" :overdue="$visit->is_overdue" /></div>
                </div>
                <dl class="info-grid">
                    <div class="info-row"><dt>Nomor surat</dt><dd>{{ $visit->letter_number ?: 'Belum dicantumkan' }}</dd></div>
                    <div class="info-row"><dt>Putaran persetujuan</dt><dd>Putaran {{ $visit->approval_round }}</dd></div>
                    <div class="info-row"><dt>Tanggal mulai</dt><dd>{{ $visit->start_at->translatedFormat('l, d F Y') }}</dd></div>
                    <div class="info-row"><dt>Tanggal selesai</dt><dd>{{ $visit->end_at->translatedFormat('l, d F Y') }}</dd></div>
                    <div class="info-row"><dt>PIC unit kerja</dt><dd>{{ $visit->picUnitKerja?->kode_unit }} · {{ $visit->picUnitKerja?->nama_unit }}</dd></div>
                    <div class="info-row"><dt>Direktorat PIC</dt><dd>{{ $visit->picUnitKerja?->direktorat?->nama_direktorat ?: 'Belum tersedia' }}</dd></div>
                    <div class="info-row field-full"><dt>Keperluan</dt><dd class="preserve-lines">{{ $visit->purpose }}</dd></div>
                    @if ($visit->cancelled_reason)
                        <div class="info-row field-full"><dt>Alasan pembatalan</dt><dd class="preserve-lines">{{ $visit->cancelled_reason }}</dd></div>
                    @endif
                </dl>

                <div class="detail-group">
                    <h3>Lokasi tujuan <span>{{ $visit->destination_list->count() }} unit</span></h3>
                    <div class="destination-detail-list">
                        @foreach ($visit->destination_list as $destination)
                            <div class="destination-detail-item">
                                <span>{{ $destination->kode_unit }}</span>
                                <div>
                                    <strong>{{ $destination->nama_unit_kerja }}</strong>
                                    <small>{{ collect([$destination->kab_kota, $destination->provinsi])->filter()->join(', ') }}</small>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="detail-group">
                    <h3>Peserta <span>{{ $visit->participants->count() }} orang</span></h3>
                    <div class="participants">
                        @foreach ($visit->participants as $participant)
                            <span class="person-chip"><strong>{{ $participant->name }}</strong> · {{ $participant->organizational_unit ?: 'Unit belum tersedia' }}</span>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="card section-card">
                <div class="section-heading">
                    <h2>Riwayat Persetujuan Rencana</h2>
                </div>
                @if ($visit->approvals->isNotEmpty())
                    <ol class="timeline">
                        @foreach ($visit->approvals->sortBy('round') as $approval)
                            <li class="timeline-item">
                                <h3>Putaran {{ $approval->round }} · {{ $approval->decision === 'APPROVED' ? 'Disetujui' : 'Ditolak' }}</h3>
                                <p class="preserve-lines">{{ $approval->notes ?: 'Tanpa catatan.' }}</p>
                                <p>Oleh {{ $actorNames[$approval->acted_by_user_id] ?? 'Moderator' }}</p>
                                <time datetime="{{ $approval->decided_at->toIso8601String() }}">{{ $approval->decided_at->translatedFormat('d M Y, H:i') }} WIB</time>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-empty-state title="Belum ada keputusan moderator." />
                @endif
            </section>
        </div>

        <aside class="stack" aria-label="Laporan dan riwayat status">
            <section class="card section-card">
                <div class="section-heading">
                    <h2>Laporan Kunjungan</h2>
                </div>
                @can('uploadReport', $visit)
                    <form method="POST" action="{{ route('kunjungan.reports.store', $visit) }}" enctype="multipart/form-data" class="report-upload">
                        @csrf
                        <div class="field">
                            <label for="report">{{ $visit->currentReport?->status === \App\Enums\VisitReportStatus::Rejected ? 'Unggah perbaikan laporan' : 'Unggah laporan kunjungan' }}</label>
                            <input class="input @error('report') invalid @enderror" id="report" type="file" name="report" accept="application/pdf,.pdf" required aria-describedby="report-help">
                            <span class="help" id="report-help">PDF, maksimal 10 MB.</span>
                            @error('report') <span class="field-error">{{ $message }}</span> @enderror
                        </div>
                        <button class="btn btn-primary btn-sm" type="submit">Kirim Laporan</button>
                    </form>
                @endcan

                @forelse ($visit->reports as $report)
                    <div class="report-item">
                        <div class="report-meta">
                            <span class="visit-number">Versi {{ $report->version }}</span>
                            <x-status-badge :status="$report->status" />
                            <h3>{{ $report->original_filename }}</h3>
                            <p>{{ number_format($report->file_size / 1024, 1) }} KB · {{ $report->uploaded_at->translatedFormat('d M Y, H:i') }} WIB</p>
                            <p>Oleh {{ $actorNames[$report->uploaded_by_user_id] ?? 'Pengguna' }}</p>
                        </div>
                        @if ($report->review_notes)
                            <div class="report-review-note">
                                <strong>Catatan moderator</strong>
                                <p class="preserve-lines">{{ $report->review_notes }}</p>
                            </div>
                        @endif
                        <div class="actions report-actions">
                            <a target="_blank" rel="noopener" class="btn btn-light btn-sm" href="{{ route('kunjungan.reports.show', [$visit, $report]) }}">Lihat PDF</a>
                            <a class="btn btn-light btn-sm" href="{{ route('kunjungan.reports.download', [$visit, $report]) }}">Unduh</a>
                        </div>
                        @can('reviewReport', [$visit, $report])
                            <div class="actions report-actions">
                                <form method="POST" action="{{ route('kunjungan.reports.approve', [$visit, $report]) }}" data-confirm="Setujui laporan versi {{ $report->version }}?">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm">Setujui Laporan</button>
                                </form>
                                <button class="btn btn-danger btn-sm" type="button" data-dialog-open="reject-report-{{ $report->id }}" aria-haspopup="dialog">Tolak Laporan</button>
                            </div>
                            @push('modals')
                                <x-kunjungan.action-dialog :id="'reject-report-'.$report->id" :title="'Tolak Laporan Versi '.$report->version"
                                    description="Jelaskan perbaikan yang harus dilakukan oleh peserta.">
                                    <form method="POST" action="{{ route('kunjungan.reports.reject', [$visit, $report]) }}">
                                        @csrf
                                        <div class="field">
                                            <label for="reject-report-notes-{{ $report->id }}">Alasan penolakan *</label>
                                            <textarea class="textarea" id="reject-report-notes-{{ $report->id }}" name="notes" minlength="5" maxlength="2000" required></textarea>
                                        </div>
                                        <div class="form-actions">
                                            <button class="btn btn-light" type="button" data-dialog-close>Batal</button>
                                            <button class="btn btn-danger" type="submit">Tolak Laporan</button>
                                        </div>
                                    </form>
                                </x-kunjungan.action-dialog>
                            @endpush
                        @endcan
                    </div>
                @empty
                    <p class="quiet-empty">Belum ada laporan PDF. Peserta dapat mengunggah setelah kunjungan ditandai selesai.</p>
                @endforelse
            </section>

            <section class="card section-card">
                <div class="section-heading">
                    <h2>Riwayat Status</h2>
                </div>
                <ol class="timeline">
                    @forelse ($visit->statusLogs as $log)
                        <li class="timeline-item">
                            <h3>{{ $log->changes ? 'Data kunjungan diperbarui' : $log->to_status->label() }}</h3>
                            <p class="preserve-lines">{{ $log->notes }}</p>
                            @if ($log->actor_user_id)
                                <p>Oleh {{ $actorNames[$log->actor_user_id] ?? 'Pengguna' }}</p>
                            @endif
                            @if ($log->changes)
                                <dl class="change-list">
                                    @foreach ($log->changes as $label => $change)
                                        @php
                                            $from = is_array($change['from'] ?? null) ? implode(', ', $change['from']) : ($change['from'] ?? null);
                                            $to = is_array($change['to'] ?? null) ? implode(', ', $change['to']) : ($change['to'] ?? null);
                                        @endphp
                                        <div><dt>{{ $label }}</dt><dd>{{ $from ?: 'Kosong' }} &rarr; {{ $to ?: 'Kosong' }}</dd></div>
                                    @endforeach
                                </dl>
                            @endif
                            <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->translatedFormat('d M Y, H:i') }} WIB</time>
                        </li>
                    @empty
                        <li class="quiet-empty">Belum ada perubahan status yang tercatat.</li>
                    @endforelse
                </ol>
            </section>
        </aside>
    </div>

    @push('modals')
        @can('approve', $visit)
            <x-kunjungan.action-dialog id="approve-modal" title="Setujui Kunjungan" description="Pengajuan akan disetujui dan masuk ke jadwal pelaksanaan.">
                <form method="POST" action="{{ route('kunjungan.approvals.approve', $visit) }}">
                    @csrf
                    <div class="field">
                        <label for="approval-notes">Catatan untuk pegawai (opsional)</label>
                        <textarea class="textarea" id="approval-notes" name="notes" maxlength="2000"></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-light" data-dialog-close>Batal</button>
                        <button class="btn btn-success" type="submit">Ya, Setujui</button>
                    </div>
                </form>
            </x-kunjungan.action-dialog>

            <x-kunjungan.action-dialog id="reject-modal" title="Tolak Kunjungan" description="Pegawai akan melihat alasan penolakan saat memperbaiki pengajuan.">
                <form method="POST" action="{{ route('kunjungan.approvals.reject', $visit) }}">
                    @csrf
                    <div class="field">
                        <label for="rejection-notes">Alasan penolakan *</label>
                        <textarea class="textarea" id="rejection-notes" name="notes" minlength="5" maxlength="2000" required></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-light" data-dialog-close>Batal</button>
                        <button class="btn btn-danger" type="submit">Tolak Pengajuan</button>
                    </div>
                </form>
            </x-kunjungan.action-dialog>
        @endcan

        @can('cancel', $visit)
            <x-kunjungan.action-dialog id="cancel-modal" title="Batalkan Kunjungan" description="Alasan pembatalan akan disimpan dalam riwayat status.">
                <form method="POST" action="{{ route('kunjungan.visits.cancel', $visit) }}">
                    @csrf
                    <div class="field">
                        <label for="cancellation-reason">Alasan pembatalan *</label>
                        <textarea class="textarea" id="cancellation-reason" name="reason" minlength="5" maxlength="2000" required></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-light" data-dialog-close>Kembali</button>
                        <button class="btn btn-danger" type="submit">Batalkan Kunjungan</button>
                    </div>
                </form>
            </x-kunjungan.action-dialog>
        @endcan
    @endpush
</x-kunjungan.layout>
