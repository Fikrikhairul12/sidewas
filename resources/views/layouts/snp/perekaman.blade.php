<x-app-layout>
    @php
        $user = request()->user();
        $canCreate = $user->canCreateSnpPerekaman();
        $canDelete = $user->canRequestDeleteSnpPerekaman();
        $canDeletePermanently = $user->isSuperAdmin();
        $canEditArchive = $user->canManageSnpArchive();
        $usesButirWorkflow = \App\Services\SnpButirWorkflow::enabled();
        $usesStages = \App\Services\IsianUnitTahapService::enabled('snp');
        $perekamanUrl = route('snp.perekaman');
    @endphp
    <div x-data="perekamanSnpModal(@js($clusters), @js($direktorats), @js(collect(old())->only(['editor_record_id', 'butir_id', 'butir_snp'])->all()))"
        class="snp-workflow snp-workflow--letters snp-perekaman" lang="id">

        <header class="snp-workflow-heading snp-perekaman-heading">
            <h1>Perekaman SNP Dewas</h1>
            @if ($canCreate)
                <button type="button" class="snp-workflow-button snp-workflow-button--primary" @click="openCreateModal = true">
                    @include('layouts.sidebar-icon', ['icon' => 'plus'])
                    Tambah Perekaman
                </button>
            @endif
        </header>

        @if (session('success'))
            <p role="status" class="snp-workflow-notice snp-workflow-notice--success" data-snp-workflow-success>{{ session('success') }}</p>
        @endif
        @if ($noticeResults = session('perekaman_notifikasi'))
            <div class="snp-workflow-notice" role="status" data-perekaman-notice-results>
                <p class="font-semibold">Hasil pengiriman notifikasi</p>
                <ul class="mt-1 space-y-1">
                    @foreach ($noticeResults as $result)
                        <li class="break-words">{{ $result['email'] }} · {{ $result['label'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (session('error') || $errors->any())
            <div role="alert" class="snp-workflow-notice snp-workflow-notice--error" data-snp-workflow-errors>
                @if (session('error'))<p>{{ session('error') }}</p>@endif
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @include('layouts.snp.partials.perekaman-summary')

        <x-snp-surat-list :paginator="$records" :action="$perekamanUrl" :page-sizes="\App\Services\SnpPerekamanList::PAGE_SIZES"
            :enhanced="true" :show-range="true" :show-loading-rows="true" empty-message="Belum ada data perekaman SNP.">
            <x-slot:filters>
                @include('layouts.snp.partials.filter-lanjutan', [
                    'action' => $perekamanUrl,
                    'pageSize' => $records->perPage(),
                    'externalSearch' => true,
                    'embedded' => true,
                    'statusOptions' => $statusSuratOptions,
                    'legacyStatusAlias' => true,
                    'dependentSubClusters' => true,
                ])
            </x-slot:filters>
            <x-slot:active-filter-chips>
                @include('layouts.snp.partials.perekaman-filter-chips')
            </x-slot:active-filter-chips>

            <section class="space-y-3" aria-label="Daftar perekaman SNP">
                @foreach ($records as $record)
                    @include('layouts.snp.partials.perekaman-card')
                @endforeach
            </section>
        </x-snp-surat-list>

        @if ($canCreate)
        {{-- Modal Edit Perekaman --}}
        <div x-show="openEditModal" x-transition.opacity x-snp-workflow-modal="openEditModal"
            @keydown.escape.stop="openEditModal = false" data-perekaman-dialog="edit"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div role="dialog" aria-modal="true" aria-labelledby="perekaman-edit-title"
                @click.outside="openEditModal = false" x-transition
                class="w-full max-w-6xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                            Form Edit Perekaman SNP
                        </p>
                        <h2 id="perekaman-edit-title" class="mt-1 text-2xl font-bold text-slate-800">
                            <span x-text="editRecord?.id_snp"></span>
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Admin dan moderator akan masuk alur pengajuan. Super Admin langsung memperbarui data.
                        </p>
                    </div>

                    <button type="button" @click="openEditModal = false" data-snp-modal-close aria-label="Tutup dialog"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ×
                    </button>
                </div>

                <form method="POST" enctype="multipart/form-data" :action="`/snp/perekaman/${editRecord?.id}`"
                    class="px-6 py-6">
                    @csrf
                    @method('PATCH')

                    <template x-if="editRecord && selectedEditButir">
                        <div class="grid gap-5 lg:grid-cols-2">
                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Tanggal Surat
                                </label>

                                <input type="date" name="tanggal_surat" x-model="editRecord.tanggal_surat" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Status Surat
                                </label>

                                <input type="text" readonly
                                    :value="(@js($statusSuratOptions + ['tuntas' => 'Tuntas (Alur Lama)', 'dalam_proses' => 'Dalam proses']))[editRecord.status] ?? '-'"
                                    class="w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm">
                                <p class="mt-1 text-xs text-slate-500">Status mengikuti butir, tanggapan, dan hasil reviu.</p>
                            </div>

                            <div class="lg:col-span-2">
                                <label for="periode-dewas-edit" class="mb-2 block text-sm font-semibold text-slate-700">Periode Dewas</label>
                                <select id="periode-dewas-edit" name="periode_dewas" x-model="editRecord.periode_dewas"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Periode Dewas</option>
                                    @foreach (\App\Models\SnpRecord::PERIODE_DEWAS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="lg:col-span-2">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Perihal Surat
                                </label>

                                <textarea name="perihal_surat" x-model="editRecord.perihal_surat" rows="3" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></textarea>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Cluster
                                </label>

                                <select name="cluster_id" x-model="editClusterId" @change="editSubClusterId = ''" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Cluster</option>
                                    <template x-for="cluster in editClusters" :key="cluster.id">
                                            <option :value="String(cluster.id)" x-text="cluster.nama_cluster + (cluster.status === 'active' ? '' : ' (Nonaktif)')"></option>
                                        </template>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Sub-Cluster
                                </label>

                                <select name="sub_cluster_id" x-model="editSubClusterId" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Sub-Cluster</option>
                                    <template x-for="subCluster in filteredEditSubClusters" :key="subCluster.id">
                                        <option :value="String(subCluster.id)" x-text="subCluster.nama_sub_cluster"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Dokumen Surat
                                </label>

                                <input type="file" name="dokumen"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm shadow-sm file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                                <p class="mt-1 text-xs text-slate-500">
                                    Kosongkan jika tidak ingin mengganti dokumen.
                                </p>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">
                                    Dokumen Memo
                                </label>

                                <input type="file" name="dokumen_memo"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm shadow-sm file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                                <p class="mt-1 text-xs text-slate-500">
                                    Kosongkan jika tidak ingin mengganti memo.
                                </p>
                            </div>

                            <div class="lg:col-span-2">
                                <div class="rounded-2xl border border-blue-100 bg-blue-50/40 p-4">
                                    <div class="grid gap-4 lg:grid-cols-2">
                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Butir SNP
                                            </label>

                                            <select name="butir_id" x-model="selectedEditButirId" @change="syncEditButirPic()"
                                                required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <template x-for="butir in editButirs" :key="butir.id">
                                                    <option :value="String(butir.id)" x-text="butir.id_butir_snp"></option>
                                                </template>
                                            </select>
                                        </div>

                                        @unless (\App\Services\ReviuPutaranService::enabled('snp'))
                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Status Butir
                                            </label>

                                            <select name="butir_status" x-model="selectedEditButir.status" required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="terbit">Terbit</option>
                                                <option value="dalam_proses">Dalam Proses</option>
                                                <option value="diusulkan_tuntas">Diusulkan Tuntas</option>
                                                <option value="selesai_tuntas">Selesai Tuntas</option>
                                            </select>
                                        </div>
                                        @endunless

                                        <div class="lg:col-span-2">
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Isi Butir
                                            </label>

                                            <div @snp-editor-change.stop="selectedEditButir.butir_snp = $event.detail">
                                                <x-snp-butir-editor content-expression="selectedEditButir?.butir_snp"
                                                    record-expression="editRecord?.id" key-expression="'edit-' + editorSession + '-' + selectedEditButir?.id" />
                                            </div>
                                        </div>

                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Direktorat Butir
                                            </label>

                                            <select x-model="editDirektoratUtamaId"
                                                @change="selectedEditButir.pic_utama_id = ''" required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">Pilih Direktorat</option>
                                                @foreach ($direktorats as $direktorat)
                                                    <option value="{{ $direktorat->id }}">
                                                        {{ $direktorat->nama_direktorat }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                PIC Utama
                                            </label>

                                            <select name="unit_kerja_utama_id" x-model="selectedEditButir.pic_utama_id"
                                                required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">Pilih PIC Utama</option>
                                                <template x-for="unit in filteredEditUnitKerjaUtama" :key="unit.id">
                                                    <option :value="String(unit.id)"
                                                        x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></option>
                                                </template>
                                            </select>
                                        </div>

                                        <div class="lg:col-span-2">
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                PIC Pendukung
                                            </label>

                                            <div class="rounded-xl border border-slate-300 bg-white">
                                                <div class="border-b border-slate-200 p-3">
                                                    <input type="text" x-model="editPicPendukungSearch"
                                                        placeholder="Cari kode/nama unit kerja..."
                                                        class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                </div>

                                                <div x-show="selectedEditPicPendukungDetail.length > 0"
                                                    class="border-b border-slate-200 bg-slate-50 p-3">
                                                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">
                                                        PIC Pendukung Terpilih
                                                    </p>

                                                    <div class="flex flex-wrap gap-2">
                                                        <template x-for="unit in selectedEditPicPendukungDetail"
                                                            :key="unit.id">
                                                            <span
                                                                class="inline-flex items-center gap-2 rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-700">
                                                                <span
                                                                    x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>

                                                                <button type="button" @click="removeEditPicPendukung(unit.id)"
                                                                    class="text-blue-500 hover:text-red-500">
                                                                    ×
                                                                </button>
                                                            </span>
                                                        </template>
                                                    </div>
                                                </div>

                                                <div class="max-h-56 overflow-y-auto p-3">
                                                    <template x-for="unit in filteredEditAllUnitKerjaPendukung"
                                                        :key="unit.id">
                                                        <label
                                                            class="mb-2 flex cursor-pointer items-start gap-3 rounded-lg border border-slate-100 px-3 py-2 text-sm hover:bg-blue-50">
                                                            <input type="checkbox" :value="String(unit.id)"
                                                                x-model="selectedEditPicPendukung"
                                                                class="mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                                            <span>
                                                                <span class="font-bold text-slate-700"
                                                                    x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>
                                                                <br>
                                                                <span class="text-xs text-slate-500"
                                                                    x-text="unit.direktorat_nama ?? '-'"></span>
                                                            </span>
                                                        </label>
                                                    </template>
                                                </div>

                                                <template x-for="unitId in selectedEditPicPendukung"
                                                    :key="`edit-pic-pendukung-${unitId}`">
                                                    <input type="hidden" name="unit_kerja_pendukung_id[]"
                                                        :value="unitId">
                                                </template>
                                            </div>
                                        </div>

                                        <div class="lg:col-span-2">
                                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                                Komite Dewas
                                            </label>

                                            <select name="komite_id" x-model="selectedEditButir.komite_id" required
                                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">Pilih Komite</option>
                                                @foreach ($komites as $komite)
                                                    <option value="{{ $komite->id }}">
                                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div class="mt-8 flex justify-end gap-3 border-t border-slate-100 pt-5">
                        <button type="button" @click="openEditModal = false"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit"
                            class="rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        {{-- Modal Detail Butir --}}
        <div x-show="openDetailModal" x-transition.opacity x-snp-workflow-modal="openDetailModal"
            @keydown.escape.stop="openDetailModal = false" data-perekaman-dialog="detail"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div role="dialog" aria-modal="true" aria-labelledby="perekaman-detail-title"
                @click.outside="openDetailModal = false" x-transition
                class="w-full max-w-6xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div class="flex items-start gap-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-blue-50"
                            style="color: #2377b9;">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6M9 17h4" />
                            </svg>
                        </div>

                        <div>
                            <h2 id="perekaman-detail-title" class="text-2xl font-bold text-slate-800">
                                Detail Butir SNP
                            </h2>
                            <p class="mt-1 text-sm font-semibold text-slate-500" x-text="detailRecord?.id_snp ?? '-'">
                            </p>
                        </div>
                    </div>

                    <button type="button" @click="openDetailModal = false" data-snp-modal-close aria-label="Tutup dialog"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="border-b border-slate-100 px-6 py-3">
                    <p class="mb-1 text-xs font-semibold text-slate-500">Status Surat</p>
                    <span class="snp-workflow-badge" :data-status="detailRecord?.status" x-text="detailRecord?.status_label ?? '-'"></span>
                    <span class="ml-2 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800"
                        x-show="detailRecord?.arsip_tag" x-text="detailRecord?.arsip_tag"></span>
                    <x-surat-tenggat-detail expression="detailRecord?.dates" />
                    <p x-show="!detailRecord?.dates && detailRecord?.initial_deadline" class="mt-2 text-xs text-slate-600">
                        Batas tanggapan awal <span x-text="detailRecord?.initial_deadline"></span>
                    </p>
                    @unless (\App\Services\IsianUnitTahapService::enabled('snp'))
                        <p x-show="detailRecord?.batas_status_awal" class="mt-2 text-xs text-slate-500">
                            Batas pencatatan butir: <span x-text="detailRecord?.batas_status_awal"></span> (14 hari kalender dari tanggal surat).
                        </p>
                    @endunless
                </div>

                <details x-show="detailRecord?.notifications?.length" class="border-b border-slate-100 px-6 py-3">
                    <summary class="cursor-pointer text-sm font-semibold text-sidewas-blue">Notifikasi email</summary>
                    <ul class="mt-2 space-y-1 text-sm text-slate-600">
                        <template x-for="result in detailRecord?.notifications ?? []" :key="result.email">
                            <li class="break-words" x-text="result.email + ' · ' + result.label"></li>
                        </template>
                    </ul>
                    <template x-if="detailRecord?.retry_notifications">
                        <form method="POST" :action="detailRecord.retry_notifications" class="mt-3">
                            @csrf
                            <button type="submit" class="snp-workflow-button">Kirim ulang notifikasi</button>
                        </form>
                    </template>
                </details>

                <div class="flex max-h-[70vh] flex-col overflow-hidden">
                    <details class="shrink-0 border-b border-slate-100 px-6 py-3">
                        <summary class="cursor-pointer text-sm font-semibold text-sidewas-blue">Pilih atau cari butir lain</summary>
                        <div class="mt-3">
                            <div class="relative">
                                <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400"
                                    fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" />
                                </svg>
                                <input type="text" x-model="detailSearch" placeholder="Cari ID / isi butir..."
                                    class="w-full rounded-xl border-slate-300 pl-10 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div class="mt-3 max-h-48 space-y-3 overflow-y-auto pr-1">
                                <template x-for="butir in filteredDetailButirs" :key="butir.id">
                                    <button type="button" @click="selectDetailButir(butir)"
                                        class="block w-full rounded-xl border px-4 py-3 text-left transition hover:bg-blue-50"
                                        :class="String(selectedDetailButir?.id) === String(butir.id)
                                            ? 'border-blue-300 bg-blue-50'
                                            : 'border-slate-200 bg-white'">
                                        <span class="block text-sm font-bold" style="color: #2377b9;"
                                            x-text="butir.id_butir_snp"></span>
                                        <span class="mt-1 block text-sm leading-relaxed text-slate-600"
                                            x-text="butir.ringkasan"></span>
                                    </button>
                                </template>

                                <div x-show="filteredDetailButirs.length === 0"
                                    class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-400">
                                    Butir tidak ditemukan.
                                </div>
                            </div>
                        </div>
                    </details>

                    <div class="min-h-0 flex-1 overflow-y-auto p-6">
                        <template x-if="selectedDetailButir">
                            <div class="space-y-5">
                                <div>
                                    <p class="text-2xl font-bold" style="color: #2377b9;"
                                        x-text="selectedDetailButir.id_butir_snp"></p>
                                    <p class="mt-2 font-semibold text-slate-700" x-show="selectedDetailButir.status_label" x-text="selectedDetailButir.status_label"></p>
                                    <p class="mt-2 text-sm text-slate-500">
                                        Cluster:
                                        <span x-text="detailRecord?.cluster ?? '-'"></span>
                                        <template x-if="detailRecord?.sub_cluster">
                                            <span>
                                                /
                                                <span x-text="detailRecord.sub_cluster"></span>
                                            </span>
                                        </template>
                                    </p>
                                </div>

                                <x-snp-butir-preview content-expression="selectedDetailButir.butir_snp" id-expression="selectedDetailButir.id_butir_snp"
                                    items-expression="detailButirs" :expanded="true" context="Perekaman SNP" />

                                <template x-if="selectedDetailButir.putaran?.length">
                                    <section class="space-y-2">
                                        <p class="text-sm font-bold text-slate-600" x-text="detailRecord?.arsip_tag ? 'Riwayat Butir' : 'Riwayat putaran'"></p>
                                        <template x-for="round in selectedDetailButir.putaran" :key="round.key">
                                            <div class="rounded-xl bg-slate-50 p-3 text-sm text-slate-700">
                                                <p class="font-semibold" x-text="round.label"></p>
                                                <p x-show="round.mulai" x-text="'Mulai ' + round.mulai"></p>
                                                <p x-show="round.batas" x-text="'Batas ' + round.batas"></p>
                                                <p x-show="round.keputusan" x-text="round.keputusan"></p>
                                            </div>
                                        </template>
                                    </section>
                                </template>

                                <div class="space-y-3">
                                    <div
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 md:grid-cols-[150px_minmax(0,1fr)] md:items-center">
                                        <p class="text-sm font-bold text-slate-600">PIC Utama</p>
                                        <span
                                            class="inline-flex w-fit rounded-full px-4 py-1.5 text-xs font-bold text-white"
                                            style="background-color: #6bb17e;"
                                            x-text="selectedDetailButir.pic_utama"></span>
                                    </div>

                                    <div
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 md:grid-cols-[150px_minmax(0,1fr)] md:items-center">
                                        <p class="text-sm font-bold text-slate-600">PIC Pendukung</p>
                                        <div class="flex flex-wrap gap-2"
                                            x-show="selectedDetailButir.pic_pendukung.length > 0">
                                            <template x-for="unit in selectedDetailButir.pic_pendukung"
                                                :key="unit">
                                                <span
                                                    class="inline-flex rounded-full px-4 py-1.5 text-xs font-bold text-slate-700"
                                                    style="background-color: #c8e079;" x-text="unit"></span>
                                            </template>
                                        </div>
                                        <p class="text-sm text-slate-400"
                                            x-show="selectedDetailButir.pic_pendukung.length === 0">
                                            -
                                        </p>
                                    </div>

                                    <div
                                        class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 md:grid-cols-[150px_minmax(0,1fr)] md:items-center">
                                        <p class="text-sm font-bold text-slate-600">Komite Dewas</p>
                                        <span
                                            class="inline-flex w-fit rounded-full px-4 py-1.5 text-xs font-bold text-white"
                                            style="background-color: #2377b9;"
                                            x-text="selectedDetailButir.komite"></span>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div x-show="!selectedDetailButir"
                            class="rounded-xl border border-dashed border-slate-200 px-4 py-14 text-center text-sm text-slate-400">
                            Surat ini belum memiliki butir SNP.
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-100 px-6 py-4">
                    <button type="button" @click="openDetailModal = false"
                        class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Tutup
                    </button>

                    <button type="button" @click="openDetailModal = false"
                        class="rounded-xl px-5 py-3 text-sm font-semibold text-white hover:opacity-90"
                        style="background-color: #2377b9;">
                        Pilih Butir Ini
                    </button>
                </div>
            </div>
        </div>

        @if ($canCreate)
        {{-- Modal Tambah Perekaman --}}
        <div x-show="openCreateModal" x-transition.opacity x-snp-workflow-modal="openCreateModal"
            @keydown.escape.stop="openCreateModal = false" data-perekaman-dialog="create"
            @if ($errors->has('nomor_surat') || ($errors->any() && old('perekaman_surat')))
                x-init="openCreateModal = true; selectedClusterId = @js((string) old('cluster_id')); selectedSubClusterId = @js((string) old('sub_cluster_id'))"
            @endif
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div role="dialog" aria-modal="true" aria-labelledby="perekaman-create-title"
                @click.outside="openCreateModal = false" x-transition
                class="w-full max-w-3xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                            Form Perekaman Surat
                        </p>

                        <h2 id="perekaman-create-title" class="mt-1 text-2xl font-bold text-slate-800">
                            Tambah Perekaman SNP Dewas
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            ID SNP dan tenggat tanggapan dibuat otomatis.
                        </p>
                    </div>

                    <button type="button" @click="openCreateModal = false" data-snp-modal-close aria-label="Tutup dialog"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('snp.perekaman.store') }}" enctype="multipart/form-data"
                    x-data="snpPerekamanForm(@js([
                        'deadline' => route('snp.perekaman.tenggat'),
                        'emails' => route('snp.perekaman.penerima-notifikasi'),
                    ]), @js([
                        'date' => is_string(old('tanggal_surat')) ? old('tanggal_surat') : '',
                        'notify' => (bool) old('kirim_notifikasi'),
                        'recipients' => collect((array) old('penerima_notifikasi', []))->filter(fn ($address) => is_string($address))->values()->all(),
                    ]))" @submit="if (!$event.defaultPrevented) saving = true" :aria-busy="saving"
                    class="px-6 py-6">
                    @csrf
                    <input type="hidden" name="perekaman_surat" value="1">

                    @php
                        $recordErrors = collect($errors->messages())->except('nomor_surat')->flatten();
                    @endphp
                    @if ($recordErrors->isNotEmpty())
                        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                            <p class="font-semibold">Data belum bisa disimpan.</p>
                            <ul class="mt-2 list-disc pl-5">
                                @foreach ($recordErrors as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="grid gap-5 lg:grid-cols-2">
                        <div x-data="snpLetterNumber(@js(route('snp.perekaman.cek-nomor-surat')), null, @js($errors->first('nomor_surat')))">
                            <label for="snp-create-letter-number" class="mb-2 block text-sm font-semibold text-slate-700">
                                Nomor Surat
                            </label>
                            <input id="snp-create-letter-number" type="text" name="nomor_surat" value="{{ old('nomor_surat') }}" required maxlength="255"
                                x-ref="letterNumber" @input="editNumber($el)" @change="checkNumber($el)"
                                aria-describedby="snp-create-letter-error" :aria-invalid="String(!!numberError)"
                                placeholder="Contoh: B/XXXX/MMYYYY"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <p id="snp-create-letter-error" role="status" x-show="numberError" x-text="numberError"
                                class="mt-1 text-sm text-red-700" style="display: none;">{{ $errors->first('nomor_surat') }}</p>
                        </div>

                        <div>
                            <label for="snp-create-letter-date" class="mb-2 block text-sm font-semibold text-slate-700">
                                Tanggal Surat
                            </label>
                            <input id="snp-create-letter-date" type="date" name="tanggal_surat" value="{{ old('tanggal_surat') }}" required
                                @change="previewDeadline($el.value)" aria-describedby="snp-create-deadline-rule"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <p id="snp-create-deadline-rule" class="mt-1 text-xs text-slate-500">
                                Tenggat tanggapan dihitung 14 hari kerja mulai hari kerja setelah tanggal surat.
                            </p>
                            <p x-show="deadline" x-cloak role="status" data-snp-deadline-preview
                                class="mt-1 text-sm font-semibold" :class="deadlineError ? 'text-red-700' : 'text-slate-700'" x-text="deadline"></p>
                        </div>

                        <div class="lg:col-span-2">
                            <label for="periode-dewas-create" class="mb-2 block text-sm font-semibold text-slate-700">Periode Dewas</label>
                            <select id="periode-dewas-create" name="periode_dewas"
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Periode Dewas</option>
                                @foreach (\App\Models\SnpRecord::PERIODE_DEWAS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('periode_dewas') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Perihal Surat
                            </label>
                            <textarea name="perihal_surat" rows="3" required placeholder="Masukkan perihal surat..."
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('perihal_surat') }}</textarea>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Dokumen Surat
                            </label>

                            <input type="file" name="dokumen"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format: PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Dokumen Memo
                            </label>

                            <input type="file" name="dokumen_memo"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Format: PDF, Word, Excel, JPG, PNG. Maksimal 5 MB.
                            </p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Cluster
                            </label>
                            <select name="cluster_id" x-model="selectedClusterId" @change="selectedSubClusterId = ''" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Cluster</option>
                                @foreach ($clusters->where('status', 'active') as $cluster)
                                    <option value="{{ $cluster->id }}">
                                        {{ $cluster->nama_cluster }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Sub-Cluster
                            </label>
                            <select name="sub_cluster_id" x-model="selectedSubClusterId" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Sub-Cluster</option>
                                <template x-for="subCluster in filteredSubClusters" :key="subCluster.id">
                                    <option :value="subCluster.id" x-text="subCluster.nama_sub_cluster"></option>
                                </template>
                            </select>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Status
                            </label>
                            <div
                                class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-600">
                                Draft otomatis
                            </div>
                        </div>
                    </div>

                    @include('layouts.snp.partials.perekaman-notification-fields')

                    <div class="mt-5 flex justify-end gap-3">
                        <button type="button" @click="openCreateModal = false"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit" :disabled="saving"
                            class="rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm hover:opacity-90 disabled:opacity-50"
                            style="background-color: #2377b9;">
                            <span x-show="!saving">Simpan Perekaman Surat</span>
                            <span x-show="saving" x-cloak x-text="notify ? 'Menyimpan dan mengirim…' : 'Menyimpan…'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        @if ($canCreate)
        {{-- Modal Tambah Butir --}}
        <div x-show="openButirModal" x-transition.opacity x-snp-workflow-modal="openButirModal"
            @keydown.escape.stop="openButirModal = false" data-perekaman-dialog="add-butir"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8"
            style="display: none;">
            <div role="dialog" aria-modal="true" aria-labelledby="perekaman-add-butir-title"
                @click.outside="openButirModal = false" x-transition
                class="w-full max-w-4xl overflow-hidden rounded-2xl bg-white shadow-2xl">

                <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wide" style="color: #2377b9;">
                            Tambah Butir SNP
                        </p>
                        <h2 id="perekaman-add-butir-title" class="mt-1 text-2xl font-bold text-slate-800">
                            Surat <span x-text="selectedRecord?.id_snp"></span>
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            ID Butir SNP akan dibuat otomatis.
                        </p>
                    </div>

                    <button type="button" @click="openButirModal = false" data-snp-modal-close aria-label="Tutup dialog"
                        class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        ✕
                    </button>
                </div>

                <form method="POST" :action="`/snp/perekaman/${selectedRecord?.id}/butir`" class="px-6 py-6">
                    @csrf

                    <div class="grid gap-5 lg:grid-cols-2">
                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Isi Butir SNP
                            </label>
                            <div @snp-editor-change.stop="newButirContent = $event.detail">
                                <x-snp-butir-editor content-expression="newButirContent" record-expression="selectedRecord?.id"
                                    key-expression="'new-' + editorSession + '-' + selectedRecord?.id" />
                            </div>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Direktorat Penanggung Jawab
                            </label>
                            <select x-model="selectedDirektoratUtamaId" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Direktorat</option>
                                @foreach ($direktorats as $direktorat)
                                    <option value="{{ $direktorat->id }}">
                                        {{ $direktorat->nama_direktorat }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                PIC Utama
                            </label>
                            <select name="unit_kerja_utama_id" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih PIC Utama</option>
                                <template x-for="unit in filteredUnitKerjaUtama" :key="unit.id">
                                    <option :value="unit.id"
                                        x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></option>
                                </template>
                            </select>
                        </div>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                PIC Pendukung
                            </label>

                            <div class="rounded-xl border border-slate-300 bg-white">
                                {{-- Search --}}
                                <div class="border-b border-slate-200 p-3">
                                    <input type="text" x-model="picPendukungSearch"
                                        placeholder="Cari kode/nama unit kerja, contoh: SDW, LND, KEU..."
                                        class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                </div>

                                {{-- Selected chips --}}
                                <div x-show="selectedPicPendukungDetail.length > 0"
                                    class="border-b border-slate-200 bg-slate-50 p-3">
                                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">
                                        PIC Pendukung Terpilih
                                    </p>

                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="unit in selectedPicPendukungDetail"
                                            :key="`selected-${unit.id}`">
                                            <span
                                                class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold text-slate-700"
                                                style="background-color: #c8e079;">
                                                <span x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>

                                                <button type="button" @click="removePicPendukung(unit.id)"
                                                    class="font-bold text-slate-600 hover:text-red-600">
                                                    ×
                                                </button>
                                            </span>
                                        </template>
                                    </div>
                                </div>

                                {{-- Checkbox list --}}
                                <div class="max-h-64 overflow-y-auto p-3">
                                    <div class="grid gap-2 md:grid-cols-2">
                                        <template x-for="unit in filteredAllUnitKerjaPendukung" :key="unit.id">
                                            <label
                                                class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-100 p-3 transition hover:bg-blue-50">
                                                <input type="checkbox" :value="String(unit.id)"
                                                    x-model="selectedPicPendukung"
                                                    class="mt-1 rounded border-slate-300 text-blue-600 shadow-sm focus:ring-blue-500">

                                                <span>
                                                    <span class="block text-sm font-semibold text-slate-800"
                                                        x-text="`${unit.kode_unit ?? '-'} - ${unit.nama_unit}`"></span>

                                                    <span class="mt-1 block text-xs text-slate-500"
                                                        x-text="unit.direktorat_nama"></span>
                                                </span>
                                            </label>
                                        </template>
                                    </div>

                                    <div x-show="filteredAllUnitKerjaPendukung.length === 0"
                                        class="py-8 text-center text-sm text-slate-400">
                                        Unit kerja tidak ditemukan.
                                    </div>
                                </div>
                            </div>

                            <p class="mt-1 text-xs text-slate-500">
                                Opsional. Ketik kode/nama unit, lalu centang unit kerja yang ingin dijadikan PIC
                                pendukung.
                            </p>
                        </div>

                        <template x-for="picId in selectedPicPendukung" :key="`hidden-pic-${picId}`">
                            <input type="hidden" name="unit_kerja_pendukung_id[]" :value="picId">
                        </template>

                        <div class="lg:col-span-2">
                            <label class="mb-2 block text-sm font-semibold text-slate-700">
                                Komite Dewas
                            </label>
                            <select name="komite_id" required
                                class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Pilih Komite</option>
                                @foreach ($komites as $komite)
                                    <option value="{{ $komite->id }}">
                                        {{ $komite->kode_komite }} - {{ $komite->nama_komite }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mt-8 flex justify-end gap-3 border-t border-slate-100 pt-5">
                        <button type="button" @click="openButirModal = false"
                            class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>

                        <button type="submit"
                            class="rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm hover:opacity-90"
                            style="background-color: #2377b9;">
                            Simpan Butir
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

    </div>
</x-app-layout>
