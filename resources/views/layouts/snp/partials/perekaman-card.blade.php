@php
    $isArsip = $record instanceof \App\Models\SnpArsip;
    $canChange = ! $isArsip && $canCreate && ! $record->isWorkflowClosed();
    $canRemove = ! $isArsip && $canDelete && ! $record->isWorkflowClosed();

    if ($isArsip) {
        $detailRecordPayload = $archiveDetails[$record->id];
    } else {
        $content = app(\App\Services\SnpButirContent::class);
        $workflow = app(\App\Services\SnpButirWorkflow::class);
        $butirs = $record->butirSnp->map(function ($butir) use ($content, $workflow, $usesButirWorkflow) {
            $picUtama = $butir->butirPics->firstWhere('jenis_pic', 'utama')?->unitKerja;
            $picPendukung = $butir->butirPics->where('jenis_pic', 'pendukung')->pluck('unitKerja')->filter();
            $komite = $butir->butirPics->firstWhere('jenis_pic', 'komite')?->komite;
            $closed = $usesButirWorkflow ? $butir->closed_review_id !== null : $butir->status === 'selesai_tuntas';

            return [
                'id' => $butir->id,
                'id_butir_snp' => $butir->id_butir_snp,
                'butir_snp' => $butir->butir_snp,
                'closed' => $closed,
                'status_label' => $usesButirWorkflow ? ($workflow->closedLabel($butir) ?? 'Dalam proses') : $butir->statusTindakLanjutLabel(),
                'ringkasan' => \Illuminate\Support\Str::limit($content->plain($butir->butir_snp), 150),
                'pic_utama' => $picUtama ? trim($picUtama->kode_unit.' - '.$picUtama->nama_unit, ' -') : '-',
                'pic_pendukung' => $picPendukung->map(fn ($unit) => trim($unit->kode_unit.' - '.$unit->nama_unit, ' -'))->values()->all(),
                'komite' => $komite ? trim($komite->kode_komite.' - '.$komite->nama_komite, ' -') : '-',
            ];
        })->values();
        $notifications = $notificationHistory->get($record->id, []);
        $detailRecordPayload = [
            'id' => $record->id,
            'id_snp' => $record->id_snp,
            'nomor_surat' => $record->nomor_surat,
            'status' => $record->status,
            'status_label' => $record->statusLabel(),
            'closed_count' => $butirs->where('closed', true)->count(),
            'batas_status_awal' => $record->tenggat_tanggapan_awal === null ? $record->batasStatusAwal()?->format('d/m/Y') : null,
            'initial_deadline' => $record->tenggat_tanggapan_awal?->format('d/m/Y'),
            'notifications' => $notifications,
            'retry_notifications' => collect($notifications)->contains('retryable', true)
                ? route('snp.perekaman.notifikasi.kirim-ulang', $record) : null,
            'dates' => $usesStages ? app(\App\Services\SuratTanggalService::class)->presentation($record) : null,
            'cluster' => $record->cluster?->nama_cluster,
            'sub_cluster' => $record->subCluster?->nama_sub_cluster,
            'butirs' => $butirs->all(),
        ];
    }
    if ($canChange) {
        $editRecordPayload = [
            'id' => $record->id,
            'id_snp' => $record->id_snp,
            'nomor_surat' => $record->nomor_surat,
            'tanggal_surat' => $record->tanggal_surat?->format('Y-m-d'),
            'periode_dewas' => $record->periode_dewas ?? '',
            'perihal_surat' => $record->perihal_surat,
            'cluster_id' => $record->cluster_id,
            'sub_cluster_id' => $record->sub_cluster_id,
            'status' => $record->status,
            'butirs' => $record->butirSnp->whereNull('closed_review_id')->map(function ($butir) {
                $picUtama = $butir->butirPics->firstWhere('jenis_pic', 'utama');

                return [
                    'id' => $butir->id,
                    'id_butir_snp' => $butir->id_butir_snp,
                    'butir_snp' => $butir->butir_snp,
                    'status' => $butir->status,
                    'pic_utama_id' => $picUtama?->unit_kerja_id,
                    'pic_utama_direktorat_id' => $picUtama?->unitKerja?->direktorat_id,
                    'pic_pendukung_ids' => $butir->butirPics->where('jenis_pic', 'pendukung')->pluck('unit_kerja_id')->filter()->values()->all(),
                    'komite_id' => $butir->butirPics->firstWhere('jenis_pic', 'komite')?->komite_id,
                ];
            })->values()->all(),
        ];
    }
    $documentNumber = $detailRecordPayload['id_snp'];
    $butirCount = count($detailRecordPayload['butirs']);
    $dates = $detailRecordPayload['dates'];
    $daysRemaining = $dates['days_remaining'] ?? null;
    $memoUrl = $isArsip
        ? (isset($record->berkas['dokumen-memo']) ? route('snp.arsip.dokumen', [$record->uuid, 'dokumen-memo']) : null)
        : ($record->dokumen_memo ? route('snp.perekaman.dokumen-memo', $record) : null);
    $documentUrl = $isArsip
        ? (isset($record->berkas['dokumen-surat']) ? route('snp.arsip.dokumen', [$record->uuid, 'dokumen-surat']) : null)
        : ($record->dokumen ? route('snp.perekaman.dokumen', $record) : null);
@endphp

<x-snp-surat-card :group="['record' => $record, 'butirCount' => $butirCount]" :workflow="true"
    :number="$documentNumber" :card-key="($isArsip ? 'arsip-' : 'aktif-').$record->id"
    :search-butir="false" :show-status="false" class="snp-perekaman-card" data-snp-jenis="{{ $isArsip ? 'arsip' : 'aktif' }}">
    <x-slot:progress>
        <span class="snp-perekaman-card__signals">
            <span class="snp-perekaman-card__count">{{ $butirCount }} butir</span>
            <span class="snp-workflow-badge" data-status="{{ $detailRecordPayload['status'] }}">
                <span class="sr-only">Status surat</span>{{ $detailRecordPayload['status_label'] }}
            </span>
            @if ($isArsip)
                <span class="snp-workflow-badge" data-arsip-tag>{{ $detailRecordPayload['arsip_tag'] }}</span>
            @elseif ($dates['late'] ?? false)
                <span class="snp-workflow-badge snp-perekaman-card__deadline" data-deadline="overdue">
                    @include('layouts.sidebar-icon', ['icon' => 'clock', 'iconClass' => 'h-3.5 w-3.5 shrink-0'])
                    Tindak lanjut terlambat
                </span>
            @elseif ($daysRemaining !== null && $daysRemaining <= 3)
                <span class="snp-workflow-badge snp-perekaman-card__deadline" data-deadline="soon">
                    @include('layouts.sidebar-icon', ['icon' => 'clock', 'iconClass' => 'h-3.5 w-3.5 shrink-0'])
                    {{ $daysRemaining === 0 ? 'Jatuh tempo hari ini' : 'Jatuh tempo '.$dates['batas'] }}
                </span>
            @endif
        </span>
    </x-slot:progress>

    <div class="snp-perekaman-card__sections">
        <section class="snp-perekaman-card__information">
            <h2>Informasi Surat</h2>
            <dl class="snp-perekaman-card__fields">
                <dt>Nomor surat</dt>
                <dd>{{ $record->nomor_surat ?: '-' }}</dd>
                <dt>Tanggal surat</dt>
                <dd>{{ $record->tanggal_surat?->format('d/m/Y') ?? '-' }}</dd>
                <dt>Perihal</dt>
                <dd>{{ $record->perihal_surat ?: '-' }}</dd>
                <dt>Periode Dewas</dt>
                <dd>{{ \App\Models\SnpRecord::PERIODE_DEWAS[$record->periode_dewas] ?? $record->periode_dewas ?? '-' }}</dd>
                <dt>Cluster</dt>
                <dd>{{ $detailRecordPayload['cluster'] ?? '-' }}</dd>
                <dt>Subcluster</dt>
                <dd>{{ $detailRecordPayload['sub_cluster'] ?? '-' }}</dd>
            </dl>
        </section>

        <section class="snp-perekaman-card__items">
            <h2>Ringkasan Butir SNP</h2>
            <p class="snp-perekaman-card__item-total">
                <strong>{{ $butirCount }}</strong> butir · <strong>{{ $detailRecordPayload['closed_count'] }}</strong> ditutup
            </p>
            @if ($butirCount)
                <ol class="snp-perekaman-card__previews">
                    @foreach (array_slice($detailRecordPayload['butirs'], 0, 3) as $butir)
                        <li>
                            <p class="snp-perekaman-card__item-heading">
                                <strong>{{ $butir['id_butir_snp'] }}</strong>
                                <span class="snp-workflow-badge" data-status="{{ $butir['closed'] ? 'selesai' : 'info' }}">
                                    <span class="sr-only">Status butir</span>{{ $butir['status_label'] }}
                                </span>
                            </p>
                            @if (filled($butir['ringkasan']))<p>{{ $butir['ringkasan'] }}</p>@endif
                            <dl class="snp-perekaman-card__fields">
                                <dt>PIC utama</dt>
                                <dd>{{ $butir['pic_utama'] }}</dd>
                                <dt>PIC pendukung</dt>
                                <dd>{{ $butir['pic_pendukung'] ? implode(', ', $butir['pic_pendukung']) : '-' }}</dd>
                                <dt>Komite Dewas</dt>
                                <dd>{{ $butir['komite'] }}</dd>
                            </dl>
                        </li>
                    @endforeach
                </ol>
                @if ($butirCount > 3)
                    <p class="snp-perekaman-card__item-total">+{{ $butirCount - 3 }} butir lainnya di Detail</p>
                @endif
            @else
                <p class="snp-perekaman-card__item-total">Belum ada butir SNP.</p>
            @endif
        </section>

        <section class="snp-perekaman-card__documents">
            <h2>Dokumen</h2>
            <ul>
                @foreach (['Dokumen surat' => $documentUrl, 'Dokumen memo' => $memoUrl] as $label => $downloadUrl)
                    <li>
                        @if ($downloadUrl)
                            <a class="snp-workflow-link snp-perekaman-card__download" href="{{ $downloadUrl }}" aria-label="Unduh {{ strtolower($label) }} {{ $documentNumber }}">
                                @include('layouts.sidebar-icon', ['icon' => 'download', 'iconClass' => 'h-4 w-4 shrink-0'])
                                {{ $label }}
                            </a>
                        @else
                            <span>{{ $label }}</span>
                            <span class="snp-perekaman-card__item-total">Belum tersedia</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        @include('layouts.snp.partials.perekaman-deadline')
    </div>

    <div class="snp-perekaman-card__actions">
        <button type="button" @click="openDetailModalFor(@js($detailRecordPayload))"
            class="snp-workflow-button snp-workflow-button--primary" aria-label="Detail {{ $documentNumber }}" data-perekaman-detail>
            Detail
        </button>

        @if ($canChange)
            @if ($record->isButirAdditionLocked())
                <button type="button" class="snp-workflow-button" disabled title="Butir tidak dapat ditambah karena satu-satunya butir sudah selesai tuntas.">
                    Butir Tuntas
                </button>
            @else
                <button type="button" class="snp-workflow-button" data-perekaman-add-butir
                    @click="openButirModalFor(@js(['id' => $record->id, 'id_snp' => $record->id_snp, 'nomor_surat' => $record->nomor_surat]))">
                    @include('layouts.sidebar-icon', ['icon' => 'plus'])
                    Butir
                </button>
            @endif
            <button type="button" class="snp-workflow-button" @click="openEditModalFor(@js($editRecordPayload))" data-perekaman-edit>
                @include('layouts.sidebar-icon', ['icon' => 'pencil'])
                Edit
            </button>
        @elseif ($isArsip && $canEditArchive)
            <a class="snp-workflow-button" href="{{ route('snp.arsip.edit', ['arsip' => $record->uuid]) }}">
                @include('layouts.sidebar-icon', ['icon' => 'pencil'])
                Edit
            </a>
        @endif

        @if (! $isArsip && $canDeletePermanently)
            @include('layouts.snp.partials.perekaman-permanent-delete')
        @elseif ($canRemove)
            <form method="POST" action="{{ route('snp.perekaman.destroy.request', $record) }}"
                onsubmit="return confirm('Ajukan penghapusan perekaman ini?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="snp-workflow-button snp-perekaman-card__delete" data-perekaman-delete>
                    @include('layouts.sidebar-icon', ['icon' => 'trash'])
                    Hapus
                </button>
            </form>
        @endif
    </div>
</x-snp-surat-card>
