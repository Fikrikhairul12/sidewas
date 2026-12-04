<details class="archive-detail archive-divider">
    <summary>
        <span class="archive-detail-title">Riwayat lama</span>
        @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'archive-chevron h-4 w-4'])
    </summary>
    <div class="archive-detail-body archive-stack">
        <p x-show="round.nomor_surat_direksi?.trim()">
            <strong>Nomor surat tindak lanjut lama</strong> <span x-text="round.nomor_surat_direksi"></span>
        </p>
        <p x-show="response.tanggal"><strong>Tanggal tanggapan lama</strong> <span x-text="response.tanggal"></span></p>
        <template x-for="item in history.isian.slice(1)" :key="item.key">
            <section class="archive-response archive-stack" x-data="{ attachment: form.berkas[slot(round, butir, 'isian', item)] }">
                <h3>Tanggapan lama</h3>
                <p x-show="item.nomor_surat_direksi"><strong>Nomor Surat dari Direksi</strong> <span x-text="item.nomor_surat_direksi"></span></p>
                <p x-show="item.tanggal"><strong>Tanggal tanggapan lama</strong> <span x-text="item.tanggal"></span></p>
                <div class="snp-rich-content" x-show="item.isi" x-html="snpButirHtml(item.isi)"></div>
                <p class="whitespace-pre-line" x-show="item.deliverables" x-text="item.deliverables"></p>
                <a class="archive-link" x-show="attachment?.url" :href="attachment?.url" x-text="attachment?.nama"></a>
            </section>
        </template>
        <section class="archive-response archive-stack" x-show="hasArchivedCompilation(round, butir)"
            x-data="{ attachment: form.berkas[slot(round, butir, 'kompilasi')] }">
            <h3>Kompilasi lama</h3>
            <p x-show="history.kompilasi?.tanggal" x-text="history.kompilasi?.tanggal"></p>
            <div class="snp-rich-content" x-show="history.kompilasi?.hasil_kompilasi" x-html="snpButirHtml(history.kompilasi?.hasil_kompilasi)"></div>
            <p class="whitespace-pre-line" x-show="history.kompilasi?.deliverables" x-text="history.kompilasi?.deliverables"></p>
            <a class="archive-link" x-show="attachment?.url" :href="attachment?.url" x-text="attachment?.nama"></a>
        </section>
    </div>
</details>
