<x-app-layout>
    <div class="snp-archive" data-snp-archive @beforeunload.window="confirmLeave($event)"
        x-data="snpArchiveForm(@js($formData), @js($catalogue), @js($uploadDocumentUrl), @js($uploadImageUrl), @js($butirKey))">
        <a class="archive-back archive-link" href="{{ route('snp.arsip.edit', $arsip->uuid) }}#arsip-butir-heading">← Kembali ke Daftar Butir</a>
        <noscript><p class="archive-notice archive-notice-error">Aktifkan JavaScript untuk mengisi butir.</p></noscript>

        <form action="{{ route('snp.arsip.update', $arsip->uuid) }}" method="post"
            @submit.prevent="save($el, $event.submitter?.value || 'daftar_butir')">
            @csrf
            <header class="archive-heading">
                <div>
                    <p class="archive-muted">{{ $arsip->nomor_surat ?? $arsip->perihal_surat ?? 'Arsip SNP' }}</p>
                    <h1>{{ $isNew ? 'Tambah' : 'Edit' }} Butir {{ $butirNumber }}</h1>
                </div>
            </header>
            @include('layouts.snp.arsip.notices')

            <div class="archive-tabs" role="group" aria-label="Bagian butir">
                <button type="button" class="archive-btn" :aria-pressed="section === 'butir'" @click="section = 'butir'">Data Butir</button>
                <button type="button" class="archive-btn" :aria-pressed="section === 'riwayat'" @click="section = 'riwayat'">Riwayat Butir</button>
            </div>

            <div x-data="{ butir: activeButir }">
                <section class="archive-card" x-show="section === 'butir'" aria-labelledby="arsip-data-butir">
                    <header class="archive-section-heading"><h2 id="arsip-data-butir">Data Butir</h2></header>
                    @include('layouts.snp.arsip.butir')
                </section>

                <section class="archive-card" x-show="section === 'riwayat'" style="display: none" aria-labelledby="arsip-riwayat-heading">
                    <header class="archive-section-heading">
                        <h2 id="arsip-riwayat-heading">Riwayat Butir</h2>
                    </header>
                    <div class="archive-body archive-stack">
                        <div class="archive-inline-actions archive-round-picker">
                            <label class="archive-field">
                                <span class="archive-field-label">Tahap Riwayat</span>
                                <select class="archive-input" x-model="selectedRoundKey">
                                    <template x-for="round in roundsFor(butir)" :key="round.key">
                                        <option :value="round.key" x-text="roundTitle(round)"></option>
                                    </template>
                                </select>
                            </label>
                            <button type="button" class="archive-btn archive-btn-soft" @click="addRound(butir)">+ Tambah Tindak Lanjut</button>
                        </div>
                        <template x-for="round in roundsFor(butir)" :key="round.key">
                            <div x-data="{ visited: false }"
                                x-effect="if (section === 'riwayat' && selectedRoundKey === round.key) visited = true"
                                x-show="selectedRoundKey === round.key">
                                <template x-if="visited">
                                    @include('layouts.snp.arsip.putaran')
                                </template>
                            </div>
                        </template>
                    </div>
                </section>
            </div>

            <footer class="archive-sticky-actions archive-inline-actions">
                <button type="submit" value="daftar_butir" class="archive-btn" :disabled="saving">Simpan dan Kembali</button>
                <button type="submit" value="butir_baru" class="archive-btn archive-btn-primary" :disabled="saving"
                    x-text="saving ? 'Menyimpan…' : 'Simpan dan Tambah Butir'">Simpan dan Tambah Butir</button>
            </footer>
        </form>
    </div>
</x-app-layout>
