<x-app-layout>
    <div class="snp-archive" data-snp-archive @beforeunload.window="confirmLeave($event)"
        x-data="snpArchiveForm(@js($formData), @js($catalogue), @js($uploadDocumentUrl), @js($uploadImageUrl))">
        <a href="{{ route('snp.arsip.index') }}" class="archive-back archive-link">← Kembali ke Arsip SNP</a>
        <noscript><p class="archive-notice archive-notice-error">Aktifkan JavaScript untuk mengisi arsip.</p></noscript>

        <form action="{{ $arsip ? route('snp.arsip.update', ['arsip' => $arsip->uuid]) : route('snp.arsip.store') }}"
            method="post" @submit.prevent="save($el, $event.submitter?.value)">
            @csrf
            <header class="archive-heading">
                <div>
                    <h1>{{ $arsip ? 'Edit Arsip SNP' : 'Tambah Arsip SNP' }}</h1>
                    <div class="archive-badges">
                        <span class="archive-badge archive-tag">{{ \App\Models\SnpArsip::TAG }}</span>
                        <span class="archive-badge" :class="suratStatus === 'Selesai' ? 'archive-complete' : 'archive-tag'" x-text="suratStatus"></span>
                        <span class="archive-badge" :class="incomplete ? 'archive-incomplete' : 'archive-complete'"
                            x-text="incomplete ? 'Riwayat belum lengkap' : 'Riwayat lengkap'"></span>
                    </div>
                </div>
                @if ($arsip)
                    <button type="button" class="archive-btn archive-remove" aria-haspopup="dialog" aria-controls="arsip-hapus-dialog"
                        :disabled="saving || Object.keys(uploading).length > 0"
                        @click="deleteConfirmed = false; $refs.deleteArchiveDialog.showModal()">Hapus Arsip SNP</button>
                @endif
            </header>

            @include('layouts.snp.arsip.notices')

            <section class="archive-card" aria-labelledby="arsip-data-heading">
                <header class="archive-section-heading">
                    <div class="archive-section-label">
                        <span class="archive-section-icon">@include('layouts.sidebar-icon', ['icon' => 'document', 'iconClass' => 'h-4 w-4'])</span>
                        <h2 id="arsip-data-heading">Data surat</h2>
                    </div>
                </header>
                <div class="archive-body archive-stack">
                    <div class="archive-grid archive-grid-three">
                        <label class="archive-field" x-data="snpLetterNumber(@js(route('snp.perekaman.cek-nomor-surat')), @js($arsip?->uuid))">
                            <span class="archive-field-label">Nomor Surat</span>
                            <input type="text" maxlength="255" class="archive-input" x-model="form.surat.nomor_surat"
                                x-ref="letterNumber" @input="editNumber($el)" @change="checkNumber($el)"
                                aria-describedby="snp-archive-letter-error" :aria-invalid="String(!!numberError)">
                            <span id="snp-archive-letter-error" role="status" x-show="numberError" x-text="numberError"
                                class="text-sm text-red-700" style="display: none;"></span>
                        </label>
                        <label class="archive-field">
                            <span class="archive-field-label">Tanggal Surat</span>
                            <input type="date" class="archive-input" x-model="form.surat.tanggal_surat">
                        </label>
                        <label class="archive-field">
                            <span class="archive-field-label">Periode Dewas</span>
                            <select class="archive-input" x-model="form.surat.periode_dewas">
                                <option value="">Belum diketahui</option>
                                @foreach ($periods as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="archive-field">
                        <span class="archive-field-label">Perihal Surat</span>
                        <textarea class="archive-input" rows="2" x-model="form.surat.perihal_surat" placeholder="Gunakan judul sementara jika perihal belum diketahui"></textarea>
                    </label>
                    <div class="archive-grid">
                        @include('layouts.snp.arsip.berkas', ['slotExpression' => "'dokumen-surat'", 'label' => 'Dokumen Surat'])
                        @include('layouts.snp.arsip.berkas', ['slotExpression' => "'dokumen-memo'", 'label' => 'Dokumen Memo'])
                    </div>
                    <div class="archive-grid">
                        <label class="archive-field">
                            <span class="archive-field-label">Cluster</span>
                            <select class="archive-input" x-model="form.surat.cluster_id" @change="changeCluster($event.target.value)">
                                <option value="">Pilih Cluster</option>
                                <template x-for="cluster in catalogue.clusters" :key="cluster.id">
                                    <option :value="cluster.id" x-text="label(cluster, 'nama_cluster')"></option>
                                </template>
                            </select>
                        </label>
                        <label class="archive-field">
                            <span class="archive-field-label">Sub Cluster</span>
                            <select class="archive-input" x-model="form.surat.sub_cluster_id">
                                <option value="">Pilih Sub Cluster</option>
                                <template x-for="cluster in subClusters()" :key="cluster.id">
                                    <option :value="cluster.id" x-text="label(cluster, 'nama_sub_cluster')"></option>
                                </template>
                            </select>
                        </label>
                    </div>
                </div>
            </section>

            <section class="archive-card" aria-labelledby="arsip-butir-heading">
                <header class="archive-section-heading">
                    <div class="archive-section-label">
                        <span class="archive-section-icon">@include('layouts.sidebar-icon', ['icon' => 'submission', 'iconClass' => 'h-4 w-4'])</span>
                        <h2 id="arsip-butir-heading">Daftar butir</h2>
                        <span class="archive-muted" x-text="form.butir.length + ' butir'"></span>
                    </div>
                    <button type="submit" value="butir_baru" class="archive-btn archive-btn-soft" :disabled="saving">
                        {{ $arsip ? '+ Tambah Butir' : 'Simpan Surat dan Tambah Butir' }}
                    </button>
                </header>
                <p class="archive-empty archive-divider" x-show="!form.butir.length">Belum ada butir.</p>
                @if ($arsip)
                    <ol>
                        <template x-for="(butir, index) in form.butir" :key="butir.key">
                            <li class="archive-record archive-divider">
                                <div class="archive-item-heading">
                                    <span class="archive-item-number" x-text="index + 1"></span>
                                    <span class="archive-detail-title" x-text="butirCaption(butir)"></span>
                                    <span class="archive-badge" :class="isClosed(butir) ? 'archive-complete' : 'archive-tag'"
                                        x-text="isClosed(butir) ? 'Ditutup' : 'Dalam proses'"></span>
                                </div>
                                <div class="archive-inline-actions archive-row-actions">
                                    <a class="archive-btn"
                                        :href="(@js(route('snp.arsip.butir.edit', [$arsip->uuid, 'BUTIR_KEY']))).replace('BUTIR_KEY', butir.key)"
                                        :aria-label="'Buka Butir ' + (index + 1)">Buka Butir</a>
                                    <button type="button" class="archive-link archive-remove text-xs"
                                        @click="removeButir(butir)" :aria-label="'Hapus Butir ' + (index + 1)">Hapus</button>
                                </div>
                            </li>
                        </template>
                    </ol>
                @endif
            </section>

            <section class="archive-card" aria-labelledby="arsip-tanggal-lama" x-show="unlinkedRounds().length" style="display: none">
                <header class="archive-section-heading">
                    <h2 id="arsip-tanggal-lama">Tanggal lama yang belum terhubung ke butir</h2>
                </header>
                <div class="archive-body archive-stack">
                    <template x-for="round in unlinkedRounds()" :key="roundKey(round)">
                        <div class="archive-stack">
                            <p class="archive-field-label" x-text="roundTitle(round)"></p>
                            <div class="archive-grid archive-grid-three">
                                <label class="archive-field">
                                    <span class="archive-field-label">Tanggal Mulai</span>
                                    <input type="date" class="archive-input" x-model="round.mulai">
                                </label>
                                <label class="archive-field">
                                    <span class="archive-field-label">Batas Waktu</span>
                                    <input type="date" class="archive-input" x-model="round.batas">
                                </label>
                                <label class="archive-field">
                                    <span class="archive-field-label">Hubungkan ke butir</span>
                                    <select class="archive-input" @change="assignRound(round, $event.target.value)">
                                        <option value="">Pilih butir</option>
                                        <template x-for="(butir, index) in form.butir" :key="butir.key">
                                            <option :value="butir.key" x-text="'Butir ' + (index + 1) + ' · ' + butirCaption(butir)"></option>
                                        </template>
                                    </select>
                                </label>
                            </div>
                            <button type="button" class="archive-link archive-remove justify-self-start text-xs" @click="removeRound(round)">Hapus tanggal</button>
                        </div>
                    </template>
                </div>
            </section>

            <footer class="archive-footer">
                <div>
                    <label class="archive-checkbox">
                        <input type="checkbox" x-model="form.riwayat_belum_lengkap">
                        Tandai riwayat belum lengkap
                    </label>
                    <p class="archive-muted">Tanggal dan dokumen yang belum ditemukan bisa dilengkapi nanti.</p>
                </div>
                <button type="submit" value="" class="archive-btn archive-btn-primary" :disabled="saving"
                    x-text="saving ? 'Menyimpan…' : @js($arsip ? 'Simpan perubahan' : 'Simpan arsip')">{{ $arsip ? 'Simpan perubahan' : 'Simpan arsip' }}</button>
            </footer>
        </form>

        @if ($arsip)
            <dialog id="arsip-hapus-dialog" class="archive-delete-dialog" x-ref="deleteArchiveDialog"
                aria-labelledby="arsip-hapus-title" aria-describedby="arsip-hapus-description"
                @cancel="if (deleting) $event.preventDefault()">
                <form action="{{ route('snp.arsip.destroy', $arsip->uuid) }}" method="post" class="archive-stack"
                    @submit="deleting = true">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="versi" value="{{ $arsip->versi }}">

                    <h2 id="arsip-hapus-title">Hapus Arsip SNP?</h2>
                    @if ($arsip->nomor_surat || $arsip->perihal_surat)
                        <p class="archive-muted">{{ $arsip->nomor_surat ?: $arsip->perihal_surat }}</p>
                    @endif
                    <p id="arsip-hapus-description">Arsip ini beserta butir, riwayat, dan lampirannya akan dihapus permanen.</p>
                    <label class="archive-checkbox">
                        <input type="checkbox" name="konfirmasi_hapus" value="1" x-model="deleteConfirmed" required>
                        Saya mengonfirmasi penghapusan arsip ini.
                    </label>
                    <div class="archive-inline-actions justify-end">
                        <button type="button" class="archive-btn archive-btn-soft" :disabled="deleting" autofocus
                            @click="$refs.deleteArchiveDialog.close()">Batal</button>
                        <button type="submit" class="archive-btn archive-btn-danger" disabled
                            :disabled="!deleteConfirmed || deleting">Hapus Arsip SNP</button>
                    </div>
                </form>
            </dialog>
        @endif

        @if ($history->isNotEmpty())
            <details class="archive-card archive-detail">
                <summary>
                    <span class="archive-detail-title">Riwayat perubahan</span>
                    @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'archive-chevron h-4 w-4'])
                </summary>
                <ol class="archive-detail-body archive-history">
                    @foreach ($history as $revision)
                        <li>
                            {{ $revision->versi === 1 ? 'Dibuat' : 'Diperbarui' }} oleh {{ $revision->nama_pengubah }}
                            · {{ \Illuminate\Support\Carbon::parse($revision->created_at)->format('d/m/Y H:i') }} WIB
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif
    </div>
</x-app-layout>
