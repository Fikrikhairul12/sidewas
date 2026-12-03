const entry = () => ({ isian: [], kompilasi: {}, reviu: {} });

export function snpArchiveForm(initial, catalogue, uploadDocumentUrl, uploadImageUrl) {
    return {
        form: initial,
        catalogue,
        uploadImageUrl,
        errors: [],
        fileErrors: {},
        uploading: {},
        saving: false,

        init() {
            this.form.berkas = { ...this.form.berkas };
            this.form.putaran.forEach(round => {
                round.riwayat = { ...round.riwayat };
                this.form.butir.forEach(butir => this.initializeEntry(round, butir));
            });
        },

        get incomplete() {
            const { surat, butir, berkas, riwayat_belum_lengkap: marked } = this.form;
            return marked || !surat.nomor_surat?.trim() || !surat.tanggal_surat
                || !surat.perihal_surat?.trim() || !berkas['dokumen-surat'] || butir.length === 0;
        },

        initializeEntry(round, butir) {
            const current = round.riwayat[butir.key];
            round.riwayat[butir.key] = {
                ...entry(), ...current,
                isian: current?.isian ?? [],
                kompilasi: current?.kompilasi ?? {},
                reviu: current?.reviu ?? {},
            };
        },

        newKey() {
            return crypto.randomUUID();
        },

        openDetails(key) {
            this.$nextTick(() => {
                const details = document.getElementById('arsip-' + key);
                if (details) {
                    details.open = true;
                    details.querySelector('summary')?.focus();
                }
            });
        },

        addButir() {
            const butir = { key: this.newKey(), unit_kerja_pendukung_id: [] };
            this.form.butir.push(butir);
            this.form.putaran.forEach(round => this.initializeEntry(round, butir));
            this.openDetails(butir.key);
        },

        removeButir(butir) {
            if (!window.confirm('Hapus butir ini beserta riwayatnya dari isian arsip?')) return;
            this.form.butir = this.form.butir.filter(item => item.key !== butir.key);
            this.form.putaran.forEach(round => delete round.riwayat[butir.key]);
        },

        isInitial(round) {
            return round.nomor_putaran === 0 || round.nomor_putaran === '0';
        },

        roundTitle(round) {
            if (this.isInitial(round)) return 'Tanggapan Awal';
            return round.nomor_putaran ? 'Tindak Lanjut ' + round.nomor_putaran : 'Tindak Lanjut';
        },

        addRound() {
            const number = Math.max(0, ...this.form.putaran.map(round => Number(round.nomor_putaran) || 0)) + 1;
            const round = { key: this.newKey(), nomor_putaran: number, mulai: null, batas: null, riwayat: {} };
            this.form.butir.forEach(butir => this.initializeEntry(round, butir));
            this.form.putaran.push(round);
            this.openDetails(round.key);
        },

        removeRound(round) {
            if (!window.confirm('Hapus putaran ini dari isian arsip?')) return;
            this.form.putaran = this.form.putaran.filter(item => item.key !== round.key);
        },

        addResponse(history) {
            history.isian.push({ key: this.newKey(), unit_kerja_id: null, isi: '', deliverables: '', tanggal: null });
        },

        sameId(first, second) {
            return String(first ?? '') === String(second ?? '');
        },

        label(choice, field) {
            return choice[field] + (choice.status && choice.status !== 'active' ? ' (nonaktif)' : '');
        },

        subClusters() {
            const clusterId = this.form.surat.cluster_id;
            return this.catalogue.subClusters.filter(option => !clusterId || this.sameId(option.cluster_id, clusterId));
        },

        changeCluster(value) {
            this.form.surat.cluster_id = value;
            if (!this.subClusters().some(option => this.sameId(option.id, this.form.surat.sub_cluster_id))) {
                this.form.surat.sub_cluster_id = '';
            }
        },

        primaryUnits(butir) {
            return this.catalogue.unit.filter(unit => !butir.direktorat_id
                || this.sameId(unit.direktorat_id, butir.direktorat_id)
                || this.sameId(unit.id, butir.unit_kerja_utama_id));
        },

        changeDirectorate(butir, value) {
            butir.direktorat_id = value;
            const pic = this.catalogue.unit.find(unit => this.sameId(unit.id, butir.unit_kerja_utama_id));
            if (value && pic && !this.sameId(pic.direktorat_id, value)) {
                butir.unit_kerja_utama_id = '';
            }
        },

        butirCaption(butir) {
            return window.snpButirPlain?.(butir.butir_snp)?.trim() || 'Isi butir belum tercatat';
        },

        slot(round, butir, type, response = null) {
            return [round.key, butir.key, type, response?.key].filter(Boolean).join('-');
        },

        hasHistory(round, butir) {
            const history = round.riwayat[butir.key];
            if (!history) return false;
            return Object.values(history.kompilasi).some(Boolean) || Object.values(history.reviu).some(Boolean)
                || ['kompilasi', 'reviu', 'memo-reviu'].some(type => this.form.berkas[this.slot(round, butir, type)])
                || history.isian.some(response => response.unit_kerja_id || response.isi || response.deliverables
                    || response.tanggal || this.form.berkas[this.slot(round, butir, 'isian', response)]);
        },

        roundCount(round) {
            return this.form.butir.filter(butir => this.hasHistory(round, butir)).length;
        },

        validDocumentSlots() {
            const slots = ['dokumen-surat', 'dokumen-memo'];
            for (const round of this.form.putaran) {
                for (const butir of this.form.butir) {
                    for (const type of ['kompilasi', 'reviu', 'memo-reviu']) slots.push(this.slot(round, butir, type));
                    for (const response of round.riwayat[butir.key].isian) slots.push(this.slot(round, butir, 'isian', response));
                }
            }
            return slots;
        },

        async uploadDocument(slot, input) {
            const file = input.files[0];
            if (!file) return;
            this.uploading[slot] = true;
            delete this.fileErrors[slot];
            try {
                const data = new FormData();
                data.append('file', file);
                const response = await fetch(uploadDocumentUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: this.headers(),
                    body: data,
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.token) {
                    throw new Error(result.errors?.file?.[0] || result.message || 'Dokumen gagal diunggah. Pilih kembali berkasnya.');
                }
                this.form.berkas[slot] = result;
            } catch (error) {
                this.fileErrors[slot] = error.message;
            } finally {
                delete this.uploading[slot];
                input.value = '';
            }
        },

        clearDocument(slot) {
            delete this.form.berkas[slot];
            delete this.fileErrors[slot];
        },

        headers() {
            return {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            };
        },

        showErrors(form, errors) {
            this.errors = errors;
            this.$nextTick(() => form.querySelector('[data-arsip-errors]')?.focus());
        },

        async save(element) {
            if (this.saving) return;
            if (Object.keys(this.uploading).length || element.querySelector('[data-snp-editor-busy="true"]')) {
                this.showErrors(element, ['Tunggu sampai unggahan selesai.']);
                return;
            }

            const documentSlots = this.validDocumentSlots();
            if (documentSlots.some(slot => this.fileErrors[slot])) {
                this.showErrors(element, ['Periksa unggahan dokumen yang gagal atau pilih Kosongkan untuk menyimpan tanpa dokumen tersebut.']);
                return;
            }

            this.errors = [];
            this.saving = true;
            try {
                const berkas = Object.fromEntries(documentSlots.filter(slot => this.form.berkas[slot]?.token)
                    .map(slot => [slot, this.form.berkas[slot].token]));
                const response = await fetch(element.action, {
                    method: this.form.versi ? 'PATCH' : 'POST',
                    credentials: 'same-origin',
                    headers: { ...this.headers(), 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ...this.form, berkas }),
                });
                const result = await response.json().catch(() => ({}));
                if (response.ok && result.redirect) {
                    window.location.assign(result.redirect);
                    return;
                }
                const errors = Object.values(result.errors ?? {}).flat();
                this.showErrors(element, errors.length ? errors : [result.message || 'Arsip gagal disimpan. Coba lagi.']);
            } catch {
                this.showErrors(element, ['Koneksi terputus. Isian masih tersedia di halaman ini. Coba simpan lagi.']);
            } finally {
                this.saving = false;
            }
        },
    };
}
