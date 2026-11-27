<section class="card table-card" aria-labelledby="visit-results-title">
    <div class="table-header">
        <h2 id="visit-results-title">{{ $tableTitle ?? 'Data Kunjungan' }}</h2>
        <p>Menampilkan {{ $visits->firstItem() ?? 0 }}&ndash;{{ $visits->lastItem() ?? 0 }} dari {{ $visits->total() }} kunjungan.</p>
    </div>

    @if ($visits->isNotEmpty())
        <div class="table-scroll" role="region" aria-labelledby="visit-results-title" tabindex="0">
            <table class="data-table visit-table">
                <thead>
                    <tr>
                        <th scope="col">Kunjungan</th>
                        <th scope="col">Unit Tujuan</th>
                        <th scope="col">Jadwal</th>
                        <th scope="col">PIC Unit &amp; Peserta</th>
                        <th scope="col">Status</th>
                        <th scope="col">Laporan</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($visits as $visit)
                        <tr>
                            <td>
                                <div class="visit-identity">
                                    <span class="visit-number">{{ $visit->visit_number }}</span>
                                    <a class="cell-title" href="{{ route('kunjungan.visits.show', $visit) }}">{{ $visit->title }}</a>
                                    <div class="cell-sub">{{ Str::limit($visit->purpose, 64) }}</div>
                                </div>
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
                            <td><x-status-badge :status="$visit->status" :overdue="$visit->is_overdue" /></td>
                            <td>
                                @if ($visit->currentReport)
                                    <span class="badge badge-{{ $visit->currentReport->status->color() }}">PDF v{{ $visit->currentReport->version }} · {{ $visit->currentReport->status->label() }}</span>
                                @else
                                    <span class="cell-sub">Belum tersedia</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <a class="btn btn-light btn-sm" href="{{ route('kunjungan.visits.show', $visit) }}">Detail</a>
                                    @can('update', $visit)
                                        <a class="btn btn-light btn-sm" href="{{ route('kunjungan.visits.edit', $visit) }}">Edit</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $visits->onEachSide(1)->links('components.pagination') }}
    @else
        <x-empty-state title="Kunjungan tidak ditemukan." description="Ubah kata kunci atau filter untuk mencari kembali." />
    @endif
</section>
