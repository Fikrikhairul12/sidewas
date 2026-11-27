<x-kunjungan.layout title="Persetujuan Kunjungan">
    <x-page-header title="Persetujuan Kunjungan" description="Periksa rencana sebelum kunjungan dan laporan setelah pelaksanaan." />

    <div class="stats-grid">
        <x-stat-card label="Rencana menunggu persetujuan" :value="$stats['pending']" tone="warning" href="#antrean-rencana" />
        <x-stat-card label="Laporan menunggu persetujuan" :value="$stats['reports_pending']" tone="info" href="#antrean-laporan" />
        <x-stat-card label="Rencana disetujui bulan ini" :value="$stats['approved']" tone="success" />
        <x-stat-card label="Rencana ditolak bulan ini" :value="$stats['rejected']" tone="danger" />
    </div>

    <section class="card table-card approval-queue" id="antrean-rencana" aria-labelledby="visit-queue-title">
        <div class="table-header">
            <h2 id="visit-queue-title">Antrean Rencana Kunjungan</h2>
            <p>{{ $visits->total() }} pengajuan menunggu pemeriksaan, diurutkan dari yang paling awal dikirim.</p>
        </div>

        @if ($visits->isNotEmpty())
            <div class="table-scroll" role="region" aria-labelledby="visit-queue-title" tabindex="0">
                <table class="data-table approval-table">
                    <thead>
                        <tr>
                            <th scope="col">Pengajuan</th>
                            <th scope="col">Unit Tujuan</th>
                            <th scope="col">Jadwal</th>
                            <th scope="col">PIC Unit &amp; Peserta</th>
                            <th scope="col">Putaran</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($visits as $visit)
                            <tr>
                                <td>
                                    <span class="visit-number">{{ $visit->visit_number }}</span>
                                    <a class="cell-title" href="{{ route('kunjungan.visits.show', $visit) }}">{{ $visit->title }}</a>
                                    <div class="cell-sub">Dikirim {{ $visit->submitted_at?->diffForHumans() ?? 'pada waktu yang tidak tercatat' }}</div>
                                </td>
                                <td>
                                    <div class="cell-title">{{ $visit->destination_list->first()?->nama_unit_kerja }}</div>
                                    <div class="cell-sub">
                                        {{ $visit->destination_list->first()?->kab_kota }}
                                        @if ($visit->destination_list->count() > 1)
                                            · +{{ $visit->destination_list->count() - 1 }} lokasi
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="cell-title">{{ $visit->start_at->translatedFormat('d M Y') }}</div>
                                    @unless ($visit->start_at->isSameDay($visit->end_at))
                                        <div class="cell-sub">s.d. {{ $visit->end_at->translatedFormat('d M Y') }}</div>
                                    @endunless
                                </td>
                                <td>
                                    <div class="cell-title">{{ $visit->picUnitKerja?->kode_unit }} · {{ $visit->picUnitKerja?->nama_unit }}</div>
                                    <div class="cell-sub">{{ $visit->participants_count }} peserta</div>
                                </td>
                                <td><span class="badge badge-warning">Putaran {{ $visit->approval_round }}</span></td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn-light btn-sm" href="{{ route('kunjungan.visits.show', $visit) }}">Detail</a>
                                        <form method="POST" action="{{ route('kunjungan.approvals.approve', $visit) }}" data-confirm="Setujui {{ $visit->visit_number }}?">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm">Setujui</button>
                                        </form>
                                        <button class="btn btn-danger btn-sm" type="button" data-dialog-open="reject-{{ $visit->id }}" aria-haspopup="dialog">Tolak</button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $visits->withQueryString()->fragment('antrean-rencana')->onEachSide(1)->links('components.pagination') }}
        @else
            <x-empty-state title="Tidak ada rencana yang menunggu pemeriksaan." />
        @endif
    </section>

    <section class="card table-card approval-queue" id="antrean-laporan" aria-labelledby="report-queue-title">
        <div class="table-header">
            <h2 id="report-queue-title">Antrean Laporan Kunjungan</h2>
            <p>{{ $reports->total() }} laporan PDF menunggu keputusan moderator.</p>
        </div>

        @if ($reports->isNotEmpty())
            <div class="table-scroll" role="region" aria-labelledby="report-queue-title" tabindex="0">
                <table class="data-table approval-table">
                    <thead>
                        <tr>
                            <th scope="col">Laporan</th>
                            <th scope="col">Kunjungan</th>
                            <th scope="col">Unit Tujuan</th>
                            <th scope="col">Waktu Unggah</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $report)
                            <tr>
                                <td>
                                    <span class="visit-number">Versi {{ $report->version }}</span>
                                    <div class="cell-title">{{ $report->original_filename }}</div>
                                    <div class="cell-sub">{{ number_format($report->file_size / 1024, 1) }} KB</div>
                                </td>
                                <td>
                                    <a class="cell-title" href="{{ route('kunjungan.visits.show', $report->visit) }}">{{ $report->visit->visit_number }}</a>
                                    <div class="cell-sub">{{ $report->visit->title }}</div>
                                </td>
                                <td>
                                    <div class="cell-title">{{ $report->visit->destination_list->first()?->nama_unit_kerja }}</div>
                                    <div class="cell-sub">{{ $report->visit->destination_list->first()?->kab_kota }}</div>
                                </td>
                                <td>
                                    <div class="cell-title">{{ $report->uploaded_at->translatedFormat('d M Y') }}</div>
                                    <div class="cell-sub">{{ $report->uploaded_at->format('H:i') }} WIB</div>
                                </td>
                                <td><x-status-badge :status="$report->status" /></td>
                                <td>
                                    <div class="actions">
                                        <a target="_blank" rel="noopener" class="btn btn-light btn-sm" href="{{ route('kunjungan.reports.show', [$report->visit, $report]) }}">Lihat PDF</a>
                                        <a class="btn btn-light btn-sm" href="{{ route('kunjungan.visits.show', $report->visit) }}">Detail</a>
                                        <form method="POST" action="{{ route('kunjungan.reports.approve', [$report->visit, $report]) }}" data-confirm="Setujui laporan {{ $report->visit->visit_number }}?">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm">Setujui</button>
                                        </form>
                                        <button class="btn btn-danger btn-sm" type="button" data-dialog-open="reject-report-{{ $report->id }}" aria-haspopup="dialog">Tolak</button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $reports->withQueryString()->fragment('antrean-laporan')->onEachSide(1)->links('components.pagination') }}
        @else
            <x-empty-state title="Tidak ada laporan yang menunggu pemeriksaan." />
        @endif
    </section>

    @push('modals')
        @foreach ($visits as $visit)
            <x-kunjungan.action-dialog :id="'reject-'.$visit->id" :title="'Tolak '.$visit->visit_number" :description="$visit->title">
                <form method="POST" action="{{ route('kunjungan.approvals.reject', $visit) }}">
                    @csrf
                    <div class="field">
                        <label for="reject-notes-{{ $visit->id }}">Alasan penolakan *</label>
                        <textarea class="textarea" id="reject-notes-{{ $visit->id }}" name="notes" minlength="5" maxlength="2000" required></textarea>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn-light" type="button" data-dialog-close>Batal</button>
                        <button class="btn btn-danger" type="submit">Tolak Pengajuan</button>
                    </div>
                </form>
            </x-kunjungan.action-dialog>
        @endforeach

        @foreach ($reports as $report)
            <x-kunjungan.action-dialog :id="'reject-report-'.$report->id" :title="'Tolak Laporan '.$report->visit->visit_number"
                description="Alasan penolakan akan ditampilkan kepada peserta sebagai dasar perbaikan laporan.">
                <form method="POST" action="{{ route('kunjungan.reports.reject', [$report->visit, $report]) }}">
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
        @endforeach
    @endpush
</x-kunjungan.layout>
