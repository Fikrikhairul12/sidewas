import { renderSnpButir, snpButirPlain } from './snp-butir-content';
import { readSnpButir } from './snp-butir-reader';

function inputClusters(clusters, existing = null) {
    return clusters.filter(cluster => cluster.status === 'active' || String(cluster.id) === String(existing?.cluster_id));
}

function inputSubClusters(cluster, existing = null) {
    if (!cluster) return [];
    const sameCluster = String(cluster.id) === String(existing?.cluster_id);
    const previous = existing?.sub_cluster_ids || [existing?.sub_cluster_id];
    return (cluster.sub_clusters || []).filter(subCluster =>
        (cluster.status === 'active' && subCluster.status === 'active')
        || (sameCluster && previous.some(id => String(id) === String(subCluster.id)))
    );
}

/**
 * ============================================================
 * PEREKAMAN SNP
 * ============================================================
 */
window.perekamanSnpModal = function (clusters = [], direktorats = [], oldEditor = {}) {
    return {
        openCreateModal: false,
        openButirModal: false,
        openDetailModal: false,
        openEditModal: false,

        selectedRecord: null,
        newButirContent: '',
        editorSession: 0,
        editRecord: null,
        selectedEditButirId: null,
        detailRecord: null,
        selectedDetailButirId: null,
        detailSearch: '',

        selectedClusterId: '',
        selectedSubClusterId: '',
        selectedDirektoratUtamaId: '',
        editClusterId: '',
        editSubClusterId: '',
        editDirektoratUtamaId: '',

        picPendukungSearch: '',
        selectedPicPendukung: [],
        editPicPendukungSearch: '',
        selectedEditPicPendukung: [],

        clusters: clusters,
        direktorats: direktorats,

        init() {
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
            if (reducedMotion.matches) return;

            const metrics = [...this.$el.querySelectorAll('[data-snp-summary-value]')]
                .map(element => ({ element, target: Number(element.dataset.snpSummaryValue) }))
                .filter(({ target }) => target > 0);
            if (!metrics.length) return;

            const format = new Intl.NumberFormat('id-ID');
            const started = performance.now();
            function countUp(time) {
                const progress = reducedMotion.matches ? 1 : Math.min((time - started) / 400, 1);
                for (const { element, target } of metrics) {
                    element.textContent = format.format(Math.round(target * (1 - (1 - progress) ** 3)));
                }
                if (progress < 1) requestAnimationFrame(countUp);
            }
            requestAnimationFrame(countUp);
        },

        openButirModalFor(record) {
            this.selectedRecord = record;
            this.newButirContent = String(oldEditor.editor_record_id) === String(record.id) && !oldEditor.butir_id
                ? (oldEditor.butir_snp ?? '') : '';
            this.editorSession++;
            this.selectedClusterId = '';
            this.selectedSubClusterId = '';
            this.selectedDirektoratUtamaId = '';
            this.picPendukungSearch = '';
            this.selectedPicPendukung = [];
            this.openButirModal = true;
        },

        openEditModalFor(record) {
            this.editRecord = JSON.parse(JSON.stringify(record));
            this.editorSession++;
            this.selectedEditButirId = record.butirs?.[0]?.id ? String(record.butirs[0].id) : null;
            if (String(oldEditor.editor_record_id) === String(record.id) && oldEditor.butir_id) {
                const restored = this.editRecord.butirs.find(butir => String(butir.id) === String(oldEditor.butir_id));
                if (restored) {
                    restored.butir_snp = oldEditor.butir_snp ?? restored.butir_snp;
                    this.selectedEditButirId = String(restored.id);
                }
            }
            this.editClusterId = record.cluster_id ? String(record.cluster_id) : '';
            this.editSubClusterId = '';
            this.editPicPendukungSearch = '';
            this.openEditModal = true;

            this.$nextTick(() => {
                this.editSubClusterId = record.sub_cluster_id ? String(record.sub_cluster_id) : '';
                this.syncEditButirPic();
            });
        },

        openDetailModalFor(record) {
            this.detailRecord = record;
            this.detailSearch = '';
            this.selectedDetailButirId = record.butirs?.[0]?.id ?? null;
            this.openDetailModal = true;
        },

        selectDetailButir(butir) {
            this.selectedDetailButirId = butir.id;
        },

        get detailButirs() {
            return this.detailRecord?.butirs ?? [];
        },

        get filteredDetailButirs() {
            const keyword = this.detailSearch.toLowerCase().trim();

            if (!keyword) {
                return this.detailButirs;
            }

            return this.detailButirs.filter(butir => {
                const id = String(butir.id_butir_snp || '').toLowerCase();
                const isi = snpButirPlain(butir.butir_snp).toLowerCase();

                return id.includes(keyword) || isi.includes(keyword);
            });
        },

        get selectedDetailButir() {
            const selected = this.detailButirs.find(butir => String(butir.id) === String(this.selectedDetailButirId));

            if (selected) {
                return selected;
            }

            return this.filteredDetailButirs[0] ?? null;
        },

        get filteredSubClusters() {
            const cluster = this.clusters.find(item => String(item.id) === String(this.selectedClusterId));
            return inputSubClusters(cluster);
        },

        get editClusters() {
            return inputClusters(this.clusters, this.editRecord);
        },

        get filteredEditSubClusters() {
            const cluster = this.clusters.find(item => String(item.id) === String(this.editClusterId));
            return inputSubClusters(cluster, this.editRecord);
        },

        get filteredUnitKerjaUtama() {
            const direktorat = this.direktorats.find(item => String(item.id) === String(this.selectedDirektoratUtamaId));
            return direktorat ? direktorat.unit_kerja : [];
        },

        get filteredEditUnitKerjaUtama() {
            const direktorat = this.direktorats.find(item => String(item.id) === String(this.editDirektoratUtamaId));
            return direktorat ? direktorat.unit_kerja : [];
        },

        get allUnitKerjaPendukung() {
            return this.direktorats.flatMap(direktorat => {
                return (direktorat.unit_kerja || []).map(unit => ({
                    ...unit,
                    direktorat_nama: direktorat.nama_direktorat,
                }));
            });
        },

        get filteredAllUnitKerjaPendukung() {
            const keyword = this.picPendukungSearch.toLowerCase().trim();

            if (!keyword) {
                return this.allUnitKerjaPendukung;
            }

            return this.allUnitKerjaPendukung.filter(unit => {
                const kode = String(unit.kode_unit || '').toLowerCase();
                const nama = String(unit.nama_unit || '').toLowerCase();
                const direktorat = String(unit.direktorat_nama || '').toLowerCase();

                return kode.includes(keyword)
                    || nama.includes(keyword)
                    || direktorat.includes(keyword);
            });
        },

        get editButirs() {
            return this.editRecord?.butirs ?? [];
        },

        get selectedEditButir() {
            return this.editButirs.find(butir => String(butir.id) === String(this.selectedEditButirId))
                ?? this.editButirs[0]
                ?? null;
        },

        syncEditButirPic() {
            const butir = this.selectedEditButir;

            this.editDirektoratUtamaId = butir?.pic_utama_direktorat_id
                ? String(butir.pic_utama_direktorat_id)
                : '';
            this.selectedEditPicPendukung = (butir?.pic_pendukung_ids ?? [])
                .filter(id => id !== null && id !== undefined && id !== '')
                .map(id => String(id));

            this.$nextTick(() => {
                if (butir?.pic_utama_id) {
                    butir.pic_utama_id = String(butir.pic_utama_id);
                }

                if (butir?.komite_id) {
                    butir.komite_id = String(butir.komite_id);
                }
            });
        },

        get filteredEditAllUnitKerjaPendukung() {
            const keyword = this.editPicPendukungSearch.toLowerCase().trim();

            if (!keyword) {
                return this.allUnitKerjaPendukung;
            }

            return this.allUnitKerjaPendukung.filter(unit => {
                const kode = String(unit.kode_unit || '').toLowerCase();
                const nama = String(unit.nama_unit || '').toLowerCase();
                const direktorat = String(unit.direktorat_nama || '').toLowerCase();

                return kode.includes(keyword)
                    || nama.includes(keyword)
                    || direktorat.includes(keyword);
            });
        },

        get selectedPicPendukungDetail() {
            return this.allUnitKerjaPendukung.filter(unit => {
                return this.selectedPicPendukung.includes(String(unit.id));
            });
        },

        get selectedEditPicPendukungDetail() {
            return this.allUnitKerjaPendukung.filter(unit => {
                return this.selectedEditPicPendukung.includes(String(unit.id));
            });
        },

        removePicPendukung(id) {
            this.selectedPicPendukung = this.selectedPicPendukung.filter(item => String(item) !== String(id));
        },

        removeEditPicPendukung(id) {
            this.selectedEditPicPendukung = this.selectedEditPicPendukung.filter(item => String(item) !== String(id));
        },
    };
};

/**
 * ============================================================
 * TANGGAPAN SNP
 * ============================================================
 */
window.tanggapanSnpPage = function () {
    return {
        openModal: false,
        openDetailModal: false,
        openEditModal: false,
        selectedButir: null,
        detailButir: null,
        editTanggapan: { tanggapan: '', deliverables: '', ubah_tgl: '' },
        selectedDetailPicId: null,
        selectedDetailRoundId: null,
        detailSearch: '',

        openDetailModalFor(butir) {
            this.detailButir = butir;
            this.detailSearch = '';
            this.selectedDetailRoundId = butir.rounds?.find(round => round.is_current)?.id ?? null;
            this.selectedDetailPicId = this.detailPics[0]?.id ?? null;
            this.openDetailModal = true;
        },

        get detailRounds() {
            return this.detailButir?.rounds ?? [];
        },

        get detailRound() {
            return this.detailRounds.find(round => String(round.id) === String(this.selectedDetailRoundId))
                ?? this.detailRounds.find(round => round.is_current)
                ?? null;
        },

        selectDetailRound(id) {
            this.selectedDetailRoundId = id;
            this.detailSearch = '';
            this.selectedDetailPicId = this.detailPics[0]?.id ?? null;
        },

        selectDetailPic(pic) {
            this.selectedDetailPicId = pic.id;
        },

        get detailPics() {
            return this.detailRound?.pic_tanggapans ?? this.detailButir?.pic_tanggapans ?? [];
        },

        get filteredDetailPics() {
            const keyword = this.detailSearch.toLowerCase().trim();

            if (!keyword) {
                return this.detailPics;
            }

            return this.detailPics.filter(pic => {
                const unit = String(pic.unit_label || '').toLowerCase();
                const tanggapan = String(pic.tanggapan || '').toLowerCase();
                const deliverables = String(pic.deliverables || '').toLowerCase();

                return unit.includes(keyword)
                    || tanggapan.includes(keyword)
                    || deliverables.includes(keyword);
            });
        },

        get selectedDetailPic() {
            const selected = this.filteredDetailPics.find(pic => String(pic.id) === String(this.selectedDetailPicId));

            if (selected) {
                return selected;
            }

            return this.filteredDetailPics[0] ?? null;
        },

        get nextDetailPic() {
            if (this.filteredDetailPics.length === 0) {
                return null;
            }

            const currentIndex = this.filteredDetailPics.findIndex(pic => {
                return String(pic.id) === String(this.selectedDetailPic?.id);
            });

            if (currentIndex < 0) {
                return this.filteredDetailPics[0];
            }

            return this.filteredDetailPics[(currentIndex + 1) % this.filteredDetailPics.length];
        },

        selectNextDetailPic() {
            if (this.nextDetailPic) {
                this.selectDetailPic(this.nextDetailPic);
            }
        },

        openEditModalFor(tanggapan) {
            this.editTanggapan = JSON.parse(JSON.stringify(tanggapan));
            this.editTanggapan.ubah_tgl ??= '';
            this.openEditModal = true;
        },
    };
};

window.tanggapanDjsnPage = window.tanggapanSnpPage;

/**
 * ============================================================
 * PEREKAMAN RAGAB
 * ============================================================
 * Clone dari perekaman SNP.
 * Dipakai di resources/views/layouts/ragab/perekaman.blade.php
 */
window.perekamanRagabModal = function (clusters = [], direktorats = [], unitKerjas = [], module = 'ragab', oldEditor = {}) {
    const contentField = module === 'eksternal' ? 'keputusan_eksternal' : 'keputusan_ragab';
    return {
        openCreateModal: false,
        openButirModal: false,
        openDetailModal: false,
        openEditModal: false,

        selectedRecord: null,
        newButirContent: '',
        editorSession: 0,
        editRecord: null,
        selectedEditButirId: '',
        detailRecord: null,
        selectedDetailButir: null,

        selectedClusterId: '',
        selectedSubClusterIds: [],
        selectedDirektoratIds: [],
        selectedUnitKerjaIds: [],
        unitKerjaValidationMessage: '',

        unitKerjaSearch: '',
        editUnitKerjaSearch: '',
        detailSearch: '',

        clusters: clusters,
        direktorats: direktorats,
        unitKerjas: unitKerjas,

        openButirModalFor(record) {
            this.selectedRecord = record;
            this.newButirContent = String(oldEditor.editor_record_id) === String(record.id) && !oldEditor.butir_id
                ? (oldEditor[contentField] ?? '') : '';
            this.editorSession++;

            this.selectedClusterId = '';
            this.selectedSubClusterIds = [];
            this.selectedDirektoratIds = [];
            this.selectedUnitKerjaIds = [];
            this.unitKerjaValidationMessage = '';
            this.unitKerjaSearch = '';

            this.openButirModal = true;
        },

        openDetailModalFor(record) {
            this.detailRecord = record;
            this.detailSearch = '';
            this.selectedDetailButir = record?.butirs?.[0] ?? null;
            this.openDetailModal = true;
        },

        openEditModalFor(record) {
            this.editRecord = JSON.parse(JSON.stringify(record));
            this.selectedEditButirId = this.editRecord?.butirs?.[0]?.id ?? '';
            this.editorSession++;
            if (String(oldEditor.editor_record_id) === String(record.id) && oldEditor.butir_id) {
                const restored = this.editRecord.butirs.find(butir => String(butir.id) === String(oldEditor.butir_id));
                if (restored) {
                    restored[contentField] = oldEditor[contentField] ?? restored[contentField];
                    this.selectedEditButirId = restored.id;
                }
            }
            this.syncEditButir();
            this.openEditModal = true;
        },

        syncEditButir() {
            const butir = this.selectedEditButir;

            if (!butir) {
                return;
            }

            this.selectedClusterId = butir.cluster_id ? String(butir.cluster_id) : '';
            this.selectedSubClusterIds = (butir.sub_cluster_ids || (butir.sub_cluster_id ? [butir.sub_cluster_id] : []))
                .map(id => String(id));
            this.selectedDirektoratIds = (butir.direktorat_ids || []).map(id => String(id));
            this.selectedUnitKerjaIds = (butir.unit_kerja_ids || []).map(id => String(id));
            this.unitKerjaValidationMessage = '';
            this.editUnitKerjaSearch = '';
        },

        get selectedEditButir() {
            const butirs = this.editRecord?.butirs ?? [];
            return butirs.find(butir => String(butir.id) === String(this.selectedEditButirId)) ?? butirs[0] ?? null;
        },

        get editFilteredUnitKerjas() {
            const previousSearch = this.unitKerjaSearch;
            this.unitKerjaSearch = this.editUnitKerjaSearch;
            const filtered = this.filteredUnitKerjas;
            this.unitKerjaSearch = previousSearch;

            return filtered;
        },

        selectDetailButir(butir) {
            this.selectedDetailButir = butir;
        },

        get inputClusters() {
            return inputClusters(this.clusters, this.openEditModal ? this.selectedEditButir : null);
        },

        get filteredSubClusters() {
            const cluster = this.clusters.find(item => String(item.id) === String(this.selectedClusterId));
            return inputSubClusters(cluster, this.openEditModal ? this.selectedEditButir : null);
        },

        get selectedSubClusterDetail() {
            return this.filteredSubClusters.filter(subCluster => {
                return this.selectedSubClusterIds.some(id => String(id) === String(subCluster.id));
            });
        },

        removeSubCluster(id) {
            this.selectedSubClusterIds = this.selectedSubClusterIds.filter(item => String(item) !== String(id));
        },

        get filteredDetailButirs() {
            const butirs = this.detailRecord?.butirs ?? [];
            const keyword = this.detailSearch.toLowerCase().trim();

            if (!keyword) {
                return butirs;
            }

            return butirs.filter(butir => {
                const id = String(butir.id_butir_ragab || '').toLowerCase();
                const agenda = String(butir.agenda_ragab || '').toLowerCase();
                const keputusan = snpButirPlain(butir.keputusan_ragab || butir.keputusan_eksternal || '').toLowerCase();

                return id.includes(keyword)
                    || agenda.includes(keyword)
                    || keputusan.includes(keyword);
            });
        },

        get filteredUnitKerjas() {
            const keyword = this.unitKerjaSearch.toLowerCase().trim();
            const selectedDirektoratIds = this.selectedDirektoratIds.map(id => String(id));
            let unitKerjas = this.unitKerjas;

            if (selectedDirektoratIds.length > 0) {
                unitKerjas = unitKerjas
                    .map(unit => ({
                        ...unit,
                        isSelectedDirektorat: selectedDirektoratIds.includes(String(unit.direktorat_id)),
                    }))
                    .sort((a, b) => Number(b.isSelectedDirektorat) - Number(a.isSelectedDirektorat));
            }

            if (!keyword) {
                return unitKerjas;
            }

            return unitKerjas.filter(unit => {
                const kode = String(unit.kode_unit || '').toLowerCase();
                const nama = String(unit.nama_unit || '').toLowerCase();
                const direktorat = String(unit.direktorat?.nama_direktorat || unit.direktorat_nama || '').toLowerCase();

                return kode.includes(keyword)
                    || nama.includes(keyword)
                    || direktorat.includes(keyword);
            });
        },

        get selectedUnitKerjaDetail() {
            return this.unitKerjas.filter(unit => {
                return this.selectedUnitKerjaIds.includes(String(unit.id));
            });
        },

        get selectedDirektoratDetail() {
            return this.direktorats.filter(direktorat => {
                return this.selectedDirektoratIds.includes(String(direktorat.id));
            });
        },

        get missingDirektoratUnitDetail() {
            return this.selectedDirektoratDetail.filter(direktorat => {
                return !this.selectedUnitKerjaDetail.some(unit => {
                    return String(unit.direktorat_id) === String(direktorat.id);
                });
            });
        },

        removeUnitKerja(id) {
            this.selectedUnitKerjaIds = this.selectedUnitKerjaIds.filter(item => String(item) !== String(id));
            this.unitKerjaValidationMessage = '';
        },

        validateButirBeforeSubmit() {
            if (this.missingDirektoratUnitDetail.length === 0) {
                this.unitKerjaValidationMessage = '';
                return true;
            }

            const missingNames = this.missingDirektoratUnitDetail
                .map(direktorat => direktorat.nama_direktorat)
                .join(', ');

            this.unitKerjaValidationMessage = `Pilih minimal 1 PIC Unit untuk setiap direktorat terkait. Direktorat yang belum terwakili: ${missingNames}.`;
            return false;
        },

        validateEditBeforeSubmit() {
            return this.validateButirBeforeSubmit();
        },
    };
};


/**
 * ============================================================
 * REPORT SNP - MODAL CETAK CUSTOM
 * ============================================================
 * Flow:
 * - user centang surat SNP
 * - klik Cetak Report Custom
 * - modal tampil daftar butir dari surat terpilih
 * - user pilih butir dan field
 * - submit ke PDF Custom / Excel Custom
 */
document.addEventListener('DOMContentLoaded', () => {
    const openCustomReportModalBtn = document.getElementById('openCustomReportModalBtn');
    const closeCustomReportModalBtn = document.getElementById('closeCustomReportModalBtn');
    const cancelCustomReportModalBtn = document.getElementById('cancelCustomReportModalBtn');

    const customReportModal = document.getElementById('customReportModal');
    const customReportRecordIds = document.getElementById('customReportRecordIds');
    const customReportButirList = document.getElementById('customReportButirList');
    const customReportForm = document.getElementById('customReportForm');
    const customReportTanggapanUnitList = document.getElementById('customReportTanggapanUnitList');
    const customReportTindakLanjutUnitList = document.getElementById('customReportTindakLanjutUnitList');

    const selectAllCustomButirBtn = document.getElementById('selectAllCustomButirBtn');
    const selectAllCustomFieldsBtn = document.getElementById('selectAllCustomFieldsBtn');
    const selectAllTanggapanUnitBtn = document.getElementById('selectAllTanggapanUnitBtn');
    const selectAllTindakLanjutUnitBtn = document.getElementById('selectAllTindakLanjutUnitBtn');

    if (!customReportModal || !customReportRecordIds || !customReportButirList || !customReportForm) {
        return;
    }

    const allSnpRecords = customReportForm.elements.namedItem('all_records');
    const manualSnpSelection = document.getElementById('snpCustomManualSelection');
    const groupOptions = document.getElementById('snpReportGroupOptions');
    const dateOptions = document.getElementById('snpReportDateOptions');
    const letterFields = ['nomor_surat', 'tanggal_surat', 'perihal_surat'];
    const snpValidation = customReportForm.querySelector('#snpCustomReportValidation');

    const updateSnpOptions = () => {
        if (!allSnpRecords) return;

        manualSnpSelection.hidden = manualSnpSelection.disabled = allSnpRecords.checked;
        const fieldOptions = [...customReportForm.querySelectorAll('.custom-field-checkbox')];
        const checkedFields = fieldOptions.filter(input => input.checked).map(input => input.value);
        selectAllCustomFieldsBtn.textContent = checkedFields.length === fieldOptions.length ? 'Hapus Pilihan Kolom' : 'Pilih Semua Kolom';
        const selectedLetterFields = letterFields.filter(field => checkedFields.includes(field));
        dateOptions.hidden = dateOptions.querySelector('select').disabled = !selectedLetterFields.includes('tanggal_surat');
        groupOptions.hidden = groupOptions.querySelector('input').disabled = selectedLetterFields.length < 2;

        if (!snpValidation) return;
        const letterOnly = checkedFields.every(field => [...letterFields, 'jumlah_butir'].includes(field));
        const hasButirChoices = customReportButirList.querySelector('.custom-butir-checkbox');
        let error = '';
        if (!allSnpRecords.checked && !customReportRecordIds.childElementCount) {
            error = 'Centang surat di daftar atau gunakan semua hasil filter.';
        } else if (checkedFields.length === 0) {
            error = 'Pilih minimal satu kolom laporan.';
        } else if (!allSnpRecords.checked && !letterOnly && hasButirChoices
            && !customReportForm.querySelector('.custom-butir-checkbox:checked')) {
            error = 'Pilih minimal satu butir untuk laporan.';
        }

        customReportForm.querySelectorAll('[data-snp-custom-action]').forEach(button => { button.disabled = Boolean(error); });
        snpValidation.textContent = error;
        snpValidation.hidden = !error;

        return error;
    };

    customReportForm.addEventListener('change', updateSnpOptions);

    const nativeDialog = customReportModal instanceof HTMLDialogElement;
    const closeCustomReportModal = () => {
        if (nativeDialog) {
            customReportModal.close();
        } else {
            customReportModal.classList.add('hidden');
            customReportModal.classList.remove('flex');
        }
    };

    const escapeHtml = (value) => {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    };

    const renderButirOptions = (checkedRecords) => {
        customReportButirList.innerHTML = '';

        let hasButir = false;

        checkedRecords.forEach((checkbox) => {
            const recordLabel = checkbox.dataset.recordLabel || 'Surat';
            let butirs = [];

            try {
                butirs = JSON.parse(checkbox.dataset.butirs || '[]');
            } catch (error) {
                butirs = [];
            }

            const group = document.createElement('div');
            group.className = nativeDialog ? 'snp-report-butir-group' : 'rounded-xl border border-slate-200 bg-white p-4';

            const title = document.createElement('p');
            title.className = 'mb-3 text-xs font-bold uppercase tracking-wide text-slate-500';
            title.textContent = recordLabel;

            group.appendChild(title);

            if (butirs.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'text-sm text-slate-400';
                empty.textContent = 'Surat ini belum memiliki butir.';
                group.appendChild(empty);
            }

            butirs.forEach((butir) => {
                hasButir = true;

                const label = document.createElement('label');
                label.className = 'mb-2 flex cursor-pointer items-start gap-3 rounded-lg border border-slate-100 px-3 py-2 text-sm hover:bg-blue-50';

                const input = document.createElement('input');
                input.type = 'checkbox';
                input.name = 'butir_ids[]';
                input.value = butir.id;
                input.checked = true;
                input.dataset.tanggapanUnits = JSON.stringify(butir.tanggapan_units || []);
                input.dataset.tindakLanjutUnits = JSON.stringify(butir.tindak_lanjut_units || []);
                input.className = 'custom-butir-checkbox mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500';
                input.addEventListener('change', renderUnitFilters);

                const span = document.createElement('span');
                span.className = 'text-slate-700';

                const idButir = butir.id_butir_snp ?? butir.id_butir_ragab ?? butir.id_butir_rawas ?? butir.id_butir_djsn ?? butir.id_butir_eksternal ?? '-';
                const isiButir = butir.butir_snp ?? butir.keputusan_ragab ?? butir.keputusan_rawas ?? butir.butir_djsn ?? butir.keputusan_eksternal ?? butir.butir_ragab ?? butir.butir_rawas ?? butir.butir_eksternal ?? '-';
                const isSnp = Object.hasOwn(butir, 'butir_snp');
                const moduleLabels = { snp: 'SNP', ragab: 'RAGAB', rawas: 'RAWAS', djsn: 'DJSN', eksternal: 'Rapat Eksternal' };
                const moduleCode = Object.keys(moduleLabels).find((module) => Object.hasOwn(butir, `id_butir_${module}`)) || 'snp';
                const moduleLabel = moduleLabels[moduleCode];
                const contentLabel = moduleCode === 'djsn' ? 'Isi Butir Rekomendasi DJSN' : isSnp ? 'Isi Butir SNP' : `Keputusan ${moduleLabel}`;

                span.innerHTML = `
                    <span class="font-bold" style="color:#2377b9;">${escapeHtml(idButir)}</span>
                    <br>
                    <span class="snp-butir-preview__text">${escapeHtml(snpButirPlain(isiButir))}</span>
                `;

                label.appendChild(input);
                label.appendChild(span);

                span.classList.add('min-w-0');
                const option = document.createElement('div');
                option.className = 'snp-report-butir-option';
                label.className = 'flex cursor-pointer items-start gap-3 text-sm';
                const readButton = document.createElement('button');
                readButton.type = 'button';
                readButton.className = 'snp-butir-read-button';
                readButton.textContent = 'Baca isi lengkap';
                readButton.setAttribute('aria-label', `Baca isi lengkap ${idButir}`);
                readButton.addEventListener('click', (event) => {
                    event.stopPropagation();
                    readSnpButir({ id: idButir, content: isiButir, items: butirs, context: `Laporan ${moduleLabel} · ${recordLabel}`, label: contentLabel });
                });
                option.append(label, readButton);
                group.appendChild(option);
            });

            customReportButirList.appendChild(group);
        });

        if (!hasButir && (!allSnpRecords || checkedRecords.length === 0)) {
            customReportButirList.innerHTML = `
                <p class="text-sm text-slate-500">
                    ${checkedRecords.length === 0 ? 'Centang surat di daftar atau pilih semua surat.' : 'Surat yang dipilih belum memiliki butir.'}
                </p>
            `;
        }

        renderUnitFilters();
    };

    const parseUnits = (value) => {
        try {
            return JSON.parse(value || '[]');
        } catch (error) {
            return [];
        }
    };

    const getSelectedButirUnits = (datasetKey) => {
        const selectedButirs = customReportForm.querySelectorAll('.custom-butir-checkbox:checked');
        const unitMap = new Map();

        selectedButirs.forEach((checkbox) => {
            parseUnits(checkbox.dataset[datasetKey]).forEach((unit) => {
                if (unit?.id === null || unit?.id === undefined || unitMap.has(String(unit.id))) {
                    return;
                }

                unitMap.set(String(unit.id), unit);
            });
        });

        return Array.from(unitMap.values())
            .sort((first, second) => String(first.label || '').localeCompare(String(second.label || '')));
    };

    const renderUnitCheckboxList = (container, units, inputName, checkboxClass) => {
        if (!container) {
            return;
        }

        container.innerHTML = '';

        if (units.length === 0) {
            container.innerHTML = `
                <p class="text-sm text-slate-400">
                    Belum ada unit kerja dari butir terpilih.
                </p>
            `;
            return;
        }

        units.forEach((unit) => {
            const label = document.createElement('label');
            label.className = 'flex cursor-pointer items-start gap-3 rounded-lg bg-white px-3 py-2 text-sm text-slate-700 hover:bg-blue-50';

            const input = document.createElement('input');
            input.type = 'checkbox';
            input.name = inputName;
            input.value = unit.id;
            input.checked = true;
            input.className = `${checkboxClass} mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500`;

            const span = document.createElement('span');
            span.textContent = unit.label || '-';

            label.appendChild(input);
            label.appendChild(span);
            container.appendChild(label);
        });
    };

    function renderUnitFilters() {
        renderUnitCheckboxList(
            customReportTanggapanUnitList,
            getSelectedButirUnits('tanggapanUnits'),
            'tanggapan_unit_kerja_ids[]',
            'custom-tanggapan-unit-checkbox',
        );

        renderUnitCheckboxList(
            customReportTindakLanjutUnitList,
            getSelectedButirUnits('tindakLanjutUnits'),
            'tindak_lanjut_unit_kerja_ids[]',
            'custom-tindak-lanjut-unit-checkbox',
        );
    };

    const openCustomReportModal = () => {
        const checkedRecords = document.querySelectorAll('input[name="record_ids[]"]:checked');

        customReportRecordIds.innerHTML = '';

        if (checkedRecords.length === 0 && !allSnpRecords) {
            alert('Pilih minimal satu surat terlebih dahulu.');
            return;
        }

        checkedRecords.forEach((checkbox) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'record_ids[]';
            input.value = checkbox.value;

            customReportRecordIds.appendChild(input);
        });

        renderButirOptions(checkedRecords);
        updateSnpOptions();

        if (nativeDialog) {
            if (!customReportModal.open) customReportModal.showModal();
        } else {
            customReportModal.classList.remove('hidden');
            customReportModal.classList.add('flex');
        }
    };

    openCustomReportModalBtn?.addEventListener('click', openCustomReportModal);
    closeCustomReportModalBtn?.addEventListener('click', closeCustomReportModal);
    cancelCustomReportModalBtn?.addEventListener('click', closeCustomReportModal);

    customReportModal.addEventListener('click', (event) => {
        if (event.target === customReportModal) {
            closeCustomReportModal();
        }
    });

    selectAllCustomButirBtn?.addEventListener('click', () => {
        const checkboxes = customReportForm.querySelectorAll('.custom-butir-checkbox');
        const allChecked = Array.from(checkboxes).every((checkbox) => checkbox.checked);

        checkboxes.forEach((checkbox) => {
            checkbox.checked = !allChecked;
        });

        selectAllCustomButirBtn.textContent = allChecked ? 'Pilih Semua Butir' : 'Hapus Pilihan Butir';
        renderUnitFilters();
        updateSnpOptions();
    });

    selectAllCustomFieldsBtn?.addEventListener('click', () => {
        const checkboxes = customReportForm.querySelectorAll('.custom-field-checkbox');
        const allChecked = Array.from(checkboxes).every((checkbox) => checkbox.checked);

        checkboxes.forEach((checkbox) => {
            checkbox.checked = !allChecked;
        });

        selectAllCustomFieldsBtn.textContent = allChecked ? 'Pilih Semua Kolom' : 'Hapus Pilihan Kolom';
        updateSnpOptions();
    });

    selectAllTanggapanUnitBtn?.addEventListener('click', () => {
        const checkboxes = customReportForm.querySelectorAll('.custom-tanggapan-unit-checkbox');
        const allChecked = Array.from(checkboxes).every((checkbox) => checkbox.checked);

        checkboxes.forEach((checkbox) => {
            checkbox.checked = !allChecked;
        });

        selectAllTanggapanUnitBtn.textContent = allChecked ? 'Pilih Semua' : 'Hapus Pilihan';
    });

    selectAllTindakLanjutUnitBtn?.addEventListener('click', () => {
        const checkboxes = customReportForm.querySelectorAll('.custom-tindak-lanjut-unit-checkbox');
        const allChecked = Array.from(checkboxes).every((checkbox) => checkbox.checked);

        checkboxes.forEach((checkbox) => {
            checkbox.checked = !allChecked;
        });

        selectAllTindakLanjutUnitBtn.textContent = allChecked ? 'Pilih Semua' : 'Hapus Pilihan';
    });

    customReportForm.addEventListener('submit', (event) => {
        if (snpValidation) {
            if (updateSnpOptions()) event.preventDefault();
            return;
        }

        const selectedButirs = customReportForm.querySelectorAll('input[name="butir_ids[]"]:checked');
        const selectedFields = customReportForm.querySelectorAll('input[name="fields[]"]:checked');

        if (allSnpRecords && !allSnpRecords.checked && !customReportRecordIds.childElementCount) {
            event.preventDefault();
            alert('Centang surat di daftar atau pilih semua surat.');
            return;
        }

        const letterOnly = allSnpRecords && [...selectedFields].every(field => [...letterFields, 'jumlah_butir'].includes(field.value));
        const hasButirChoices = customReportButirList.querySelector('.custom-butir-checkbox');
        if (!allSnpRecords?.checked && !letterOnly && selectedButirs.length === 0 && (!allSnpRecords || hasButirChoices)) {
            event.preventDefault();
            alert('Pilih minimal satu butir untuk dicetak.');
            return;
        }

        if (selectedFields.length === 0) {
            event.preventDefault();
            alert('Pilih minimal satu kolom untuk dicetak.');
        }
    });
});

/**
 * ============================================================
 * REPORT - PILIH SEMUA RECORD
 * ============================================================
 * Dipakai di halaman report SNP/RAGAB/RAWAS/DJSN.
 */
document.addEventListener('DOMContentLoaded', () => {
    const selectAllCheckbox = document.getElementById('selectAllReportRecords');
    const recordCheckboxes = document.querySelectorAll('.record-report-checkbox');

    if (!selectAllCheckbox || recordCheckboxes.length === 0) {
        return;
    }

    const refreshSelectAllState = () => {
        const checkedCount = Array.from(recordCheckboxes).filter((checkbox) => checkbox.checked).length;

        selectAllCheckbox.checked = checkedCount === recordCheckboxes.length;
        selectAllCheckbox.indeterminate = checkedCount > 0 && checkedCount < recordCheckboxes.length;
    };

    selectAllCheckbox.addEventListener('change', () => {
        recordCheckboxes.forEach((checkbox) => {
            checkbox.checked = selectAllCheckbox.checked;
        });
    });

    recordCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', refreshSelectAllState);
    });

    refreshSelectAllState();
});

/**
 * ============================================================
 * REPORT SNP - MODAL PILIH FORMAT
 * ============================================================
 * Flow:
 * - user centang surat SNP
 * - klik Cetak Report
 * - modal pilih format PDF / Excel muncul
 */
document.addEventListener('DOMContentLoaded', () => {
    const openReportFormatModalBtn = document.getElementById('openReportFormatModalBtn');
    const closeReportFormatModalBtn = document.getElementById('closeReportFormatModalBtn');
    const reportFormatModal = document.getElementById('reportFormatModal');

    if (!reportFormatModal) {
        return;
    }

    const openReportFormatModal = () => {
        const checkedRecords = document.querySelectorAll('input[name="record_ids[]"]:checked');

        if (checkedRecords.length === 0) {
            alert('Pilih minimal satu surat terlebih dahulu.');
            return;
        }

        reportFormatModal.classList.remove('hidden');
        reportFormatModal.classList.add('flex');
    };

    const closeReportFormatModal = () => {
        reportFormatModal.classList.add('hidden');
        reportFormatModal.classList.remove('flex');
    };

    openReportFormatModalBtn?.addEventListener('click', openReportFormatModal);
    closeReportFormatModalBtn?.addEventListener('click', closeReportFormatModal);

    reportFormatModal.addEventListener('click', (event) => {
        if (event.target === reportFormatModal) {
            closeReportFormatModal();
        }
    });
});

/**
 * ============================================================
 * PEREKAMAN RAWAS
 * ============================================================
 * Clone dari perekaman SNP.
 * Dipakai di resources/views/layouts/rawas/perekaman.blade.php
 */
window.perekamanRawasModal = function (clusters = [], picOptions = [], oldEditor = {}) {
    const contentField = 'keputusan_rawas';
    return {
        openCreateModal: false,
        openButirModal: false,
        openDetailModal: false,
        openEditModal: false,

        selectedRecord: null,
        newButirContent: '',
        editorSession: 0,
        editRecord: null,
        selectedEditButirId: '',
        detailRecord: null,
        selectedDetailButir: null,

        selectedClusterId: '',
        selectedSubClusterId: '',
        selectedPicIds: [],

        picSearch: '',
        detailSearch: '',

        clusters: clusters,
        picOptions: picOptions,

        openButirModalFor(record) {
            this.selectedRecord = record;
            this.newButirContent = String(oldEditor.editor_record_id) === String(record.id) && !oldEditor.butir_id
                ? (oldEditor[contentField] ?? '') : '';
            this.editorSession++;
            this.selectedClusterId = '';
            this.selectedPicIds = [];
            this.picSearch = '';
            this.openButirModal = true;
        },

        openDetailModalFor(record) {
            this.detailRecord = record;
            this.detailSearch = '';
            this.selectedDetailButir = record?.butirs?.[0] ?? null;
            this.openDetailModal = true;
        },

        openEditModalFor(record) {
            this.editRecord = JSON.parse(JSON.stringify(record));
            this.selectedEditButirId = this.editRecord?.butirs?.[0]?.id ?? '';
            this.editorSession++;
            if (String(oldEditor.editor_record_id) === String(record.id) && oldEditor.butir_id) {
                const restored = this.editRecord.butirs.find(butir => String(butir.id) === String(oldEditor.butir_id));
                if (restored) {
                    restored[contentField] = oldEditor[contentField] ?? restored[contentField];
                    this.selectedEditButirId = restored.id;
                }
            }
            this.syncEditButir();
            this.openEditModal = true;
        },

        syncEditButir() {
            const butir = this.selectedEditButir;

            if (!butir) {
                return;
            }

            this.selectedClusterId = butir.cluster_id ? String(butir.cluster_id) : '';
            this.selectedSubClusterId = butir.sub_cluster_id ? String(butir.sub_cluster_id) : '';
            this.selectedPicIds = (butir.pic_ids || []).map(id => String(id));
            this.picSearch = '';
        },

        get selectedEditButir() {
            const butirs = this.editRecord?.butirs ?? [];
            return butirs.find(butir => String(butir.id) === String(this.selectedEditButirId)) ?? butirs[0] ?? null;
        },

        selectDetailButir(butir) {
            this.selectedDetailButir = butir;
        },

        get inputClusters() {
            return inputClusters(this.clusters, this.openEditModal ? this.selectedEditButir : null);
        },

        get filteredSubClusters() {
            const cluster = this.clusters.find(item => String(item.id) === String(this.selectedClusterId));
            return inputSubClusters(cluster, this.openEditModal ? this.selectedEditButir : null);
        },

        get filteredDetailButirs() {
            const butirs = this.detailRecord?.butirs ?? [];
            const keyword = this.detailSearch.toLowerCase().trim();

            if (!keyword) {
                return butirs;
            }

            return butirs.filter(butir => {
                const id = String(butir.id_butir_rawas || '').toLowerCase();
                const agenda = String(butir.agenda_rawas || '').toLowerCase();
                const keputusan = snpButirPlain(butir.keputusan_rawas).toLowerCase();

                return id.includes(keyword)
                    || agenda.includes(keyword)
                    || keputusan.includes(keyword);
            });
        },

        get filteredPicOptions() {
            const keyword = this.picSearch.toLowerCase().trim();

            if (!keyword) {
                return this.picOptions;
            }

            return this.picOptions.filter(pic => {
                const label = String(pic.label || '').toLowerCase();
                const subLabel = String(pic.sub_label || '').toLowerCase();
                const type = String(pic.type || '').toLowerCase();

                return label.includes(keyword)
                    || subLabel.includes(keyword)
                    || type.includes(keyword);
            });
        },

        get selectedPicDetail() {
            return this.picOptions.filter(pic => {
                return this.selectedPicIds.includes(String(pic.value));
            });
        },

        removePic(id) {
            this.selectedPicIds = this.selectedPicIds.filter(item => String(item) !== String(id));
        },
    };
};

/**
 * ============================================================
 * PEREKAMAN DJSN
 * ============================================================
 * Clone dari perekaman SNP.
 * Dipakai di resources/views/layouts/djsn/perekaman.blade.php
 */
window.perekamanDjsnModal = function (clusters = [], direktorats = [], oldEditor = {}) {
    const contentField = 'butir_djsn';
    return {
        openCreateModal: false,
        openButirModal: false,
        openDetailModal: false,
        openEditModal: false,

        selectedRecord: null,
        newButirContent: '',
        editorSession: 0,
        editRecord: null,
        selectedEditButirId: '',
        detailRecord: null,
        selectedDetailButir: null,

        selectedClusterId: '',
        selectedSubClusterId: '',
        selectedDirektoratUtamaId: '',

        picPendukungSearch: '',
        detailSearch: '',
        selectedPicPendukung: [],

        clusters: clusters,
        direktorats: direktorats,

        openButirModalFor(record) {
            this.selectedRecord = record;
            this.newButirContent = String(oldEditor.editor_record_id) === String(record.id) && !oldEditor.butir_id
                ? (oldEditor[contentField] ?? '') : '';
            this.editorSession++;
            this.selectedClusterId = '';
            this.selectedSubClusterId = '';
            this.selectedDirektoratUtamaId = '';
            this.picPendukungSearch = '';
            this.selectedPicPendukung = [];
            this.openButirModal = true;
        },

        openDetailModalFor(record) {
            this.detailRecord = record;
            this.detailSearch = '';
            this.selectedDetailButir = record?.butirs?.[0] ?? null;
            this.openDetailModal = true;
        },

        openEditModalFor(record) {
            this.editRecord = JSON.parse(JSON.stringify(record));
            this.selectedEditButirId = this.editRecord?.butirs?.[0]?.id ?? '';
            this.editorSession++;
            if (String(oldEditor.editor_record_id) === String(record.id) && oldEditor.butir_id) {
                const restored = this.editRecord.butirs.find(butir => String(butir.id) === String(oldEditor.butir_id));
                if (restored) {
                    restored[contentField] = oldEditor[contentField] ?? restored[contentField];
                    this.selectedEditButirId = restored.id;
                }
            }
            this.syncEditButir();
            this.openEditModal = true;
        },

        syncEditButir() {
            const butir = this.selectedEditButir;

            if (!butir) {
                return;
            }

            this.selectedClusterId = butir.cluster_id ? String(butir.cluster_id) : '';
            this.selectedSubClusterId = butir.sub_cluster_id ? String(butir.sub_cluster_id) : '';
            this.selectedDirektoratUtamaId = butir.direktorat_utama_id ? String(butir.direktorat_utama_id) : '';
            this.selectedPicPendukung = (butir.unit_kerja_pendukung_ids || []).map(id => String(id));
            this.picPendukungSearch = '';
        },

        get selectedEditButir() {
            const butirs = this.editRecord?.butirs ?? [];
            return butirs.find(butir => String(butir.id) === String(this.selectedEditButirId)) ?? butirs[0] ?? null;
        },

        selectDetailButir(butir) {
            this.selectedDetailButir = butir;
        },

        get inputClusters() {
            return inputClusters(this.clusters, this.openEditModal ? this.selectedEditButir : null);
        },

        get filteredSubClusters() {
            const cluster = this.clusters.find(item => String(item.id) === String(this.selectedClusterId));
            return inputSubClusters(cluster, this.openEditModal ? this.selectedEditButir : null);
        },

        get filteredDetailButirs() {
            const butirs = this.detailRecord?.butirs ?? [];
            const keyword = this.detailSearch.toLowerCase().trim();

            if (!keyword) {
                return butirs;
            }

            return butirs.filter(butir => {
                const id = String(butir.id_butir_djsn || '').toLowerCase();
                const isi = snpButirPlain(butir.butir_djsn).toLowerCase();
                const cluster = String(butir.cluster || '').toLowerCase();
                const subCluster = String(butir.sub_cluster || '').toLowerCase();

                return id.includes(keyword)
                    || isi.includes(keyword)
                    || cluster.includes(keyword)
                    || subCluster.includes(keyword);
            });
        },

        get filteredUnitKerjaUtama() {
            const direktorat = this.direktorats.find(item => String(item.id) === String(this.selectedDirektoratUtamaId));
            return direktorat ? direktorat.unit_kerja : [];
        },

        get allUnitKerjaPendukung() {
            return this.direktorats.flatMap(direktorat => {
                return (direktorat.unit_kerja || []).map(unit => ({
                    ...unit,
                    direktorat_nama: direktorat.nama_direktorat,
                }));
            });
        },

        get filteredAllUnitKerjaPendukung() {
            const keyword = this.picPendukungSearch.toLowerCase().trim();

            if (!keyword) {
                return this.allUnitKerjaPendukung;
            }

            return this.allUnitKerjaPendukung.filter(unit => {
                const kode = String(unit.kode_unit || '').toLowerCase();
                const nama = String(unit.nama_unit || '').toLowerCase();
                const direktorat = String(unit.direktorat_nama || '').toLowerCase();

                return kode.includes(keyword)
                    || nama.includes(keyword)
                    || direktorat.includes(keyword);
            });
        },

        get selectedPicPendukungDetail() {
            return this.allUnitKerjaPendukung.filter(unit => {
                return this.selectedPicPendukung.includes(String(unit.id));
            });
        },

        removePicPendukung(id) {
            this.selectedPicPendukung = this.selectedPicPendukung.filter(item => String(item) !== String(id));
        },
    };
};

/**
 * ============================================================
 * PENGAJUAN - DETAIL EDIT PEREKAMAN
 * ============================================================
 */
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('pengajuanDetailModal');
    const dialog = document.getElementById('pengajuanDetailDialog');
    const title = document.getElementById('pengajuanDetailTitle');
    const subtitle = document.getElementById('pengajuanDetailSubtitle');
    const recordKey = document.getElementById('pengajuanDetailRecordKey');
    const suratContainer = document.getElementById('pengajuanDetailSurat');
    const butirContainer = document.getElementById('pengajuanDetailButir');
    const isiButir = document.getElementById('pengajuanDetailIsiButir');

    if (!modal || !dialog || !title || !subtitle || !recordKey || !suratContainer || !butirContainer || !isiButir) {
        return;
    }

    const renderDetailRows = (container, rows = {}) => {
        container.innerHTML = '';

        Object.entries(rows).forEach(([label, value]) => {
            const wrapper = document.createElement('div');
            const labelElement = document.createElement('p');
            const valueElement = document.createElement('p');

            labelElement.className = 'text-xs font-bold uppercase tracking-wide text-slate-400';
            labelElement.textContent = label;

            valueElement.className = 'mt-1 text-sm font-semibold text-slate-700';
            valueElement.textContent = value || '-';

            wrapper.append(labelElement, valueElement);
            container.appendChild(wrapper);
        });
    };

    const openModal = (detail) => {
        title.textContent = detail.title || 'Detail Pengajuan';
        subtitle.textContent = detail.subtitle || '-';
        recordKey.textContent = detail.record_key || '-';
        renderSnpButir(isiButir, detail.isi_butir);
        const moduleLabels = { snp: 'SNP', ragab: 'RAGAB', rawas: 'RAWAS', djsn: 'DJSN', eksternal: 'Rapat Eksternal' };
        const hasButir = Object.hasOwn(moduleLabels, detail.type_code);
        const readButton = document.getElementById('pengajuanDetailBacaButir');
        const contentPanel = document.getElementById('pengajuanDetailIsiButirPanel');
        const contentLabel = document.getElementById('pengajuanDetailIsiButirLabel');
        contentPanel.classList.toggle('snp-butir-preview--expanded', hasButir);
        isiButir.classList.toggle('snp-butir-preview__text', hasButir);
        const label = detail.type_code === 'djsn' ? 'Isi Butir Rekomendasi DJSN' : detail.type_code === 'snp' ? 'Isi Butir SNP' : `Keputusan ${moduleLabels[detail.type_code]}`;
        contentLabel.textContent = hasButir ? `${label} yang Diajukan` : 'Isi Butir';
        readButton.hidden = !hasButir;
        readButton.onclick = () => readSnpButir({
            id: detail.butir?.['ID Butir'],
            content: detail.isi_butir,
            context: `Pengajuan edit ${moduleLabels[detail.type_code]} · Isi yang diajukan`,
            label,
        });
        renderDetailRows(suratContainer, detail.surat || {});
        renderDetailRows(butirContainer, detail.butir || {});

        modal.classList.remove('hidden');
        modal.classList.add('flex');
    };

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    document.querySelectorAll('[data-pengajuan-detail-trigger]').forEach((button) => {
        button.addEventListener('click', () => {
            try {
                const encodedDetail = button.dataset.detailPengajuan || '';
                openModal(JSON.parse(atob(encodedDetail)));
            } catch (error) {
                openModal({});
            }
        });
    });

    document.querySelectorAll('[data-pengajuan-detail-close]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', closeModal);
    dialog.addEventListener('click', (event) => {
        event.stopPropagation();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
});
