<x-app-layout>
    @php
        $authUser = \App\Models\User::find(auth()->id());
        $canCreateProdukHukum = $authUser?->canCreateProdukHukum() ?? false;
        $canDeleteProdukHukum = $authUser?->canDeleteProdukHukum() ?? false;
        $canViewRahasiaProdukHukum = $authUser?->canViewRahasiaProdukHukum() ?? false;
        $collectionTotal = array_sum($statusStatistics);
        $filterCount = count(array_filter(request()->only([
            'keyword', 'bidang_pengaturan', 'jenis_bentuk_peraturan', 'tahun_peraturan', 'status_peraturan',
        ]), fn ($value) => is_scalar($value) && filled($value)));
        $filterPanelOpen = $filterCount > (request()->filled('keyword') ? 1 : 0) || $errors->filters->any();
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $jenisSingkatan = $jenisOptions->mapWithKeys(fn ($jenis) => [$jenis->nama => $jenis->singkatan ?: '']);
    @endphp

    <div x-data="{
        openCreateModal: @js($canCreateProdukHukum && $errors->any()),
        fileMode: @js(old('bentuk_file', 'file')),
        relationMode: @js(old('jenis_relasi', '')),
        selectedJenis: @js(old('jenis_bentuk_peraturan', '')),
        singkatanPeraturan: @js(old('singkatan_peraturan', '')),
        jenisSingkatan: @js($jenisSingkatan),
        relatedSearch: '',
        relatedProductId: @js((string) old('produk_hukum_terkait_id', '')),
        relatedOptions: @js($relatedProdukOptions),
        filteredRelatedOptions() {
            const keyword = this.relatedSearch.toLowerCase().trim();
            return keyword === ''
                ? this.relatedOptions
                : this.relatedOptions.filter((option) => String(option.id) === String(this.relatedProductId)
                    || option.label.toLowerCase().includes(keyword));
        },
    }"
        class="workspace-container produk-hukum">
        <header class="produk-hukum-heading">
            <div>
                <h1>Produk Hukum</h1>
                <p>Cari dan kelola dokumen peraturan.</p>
            </div>
            <div class="produk-hukum-heading-actions">
                <button type="button" @click="$dispatch('open-modal', 'produk-hukum-report')"
                    class="statistics-dashboard__button" aria-haspopup="dialog">
                    @include('layouts.sidebar-icon', ['icon' => 'download', 'iconClass' => 'h-4 w-4'])
                    Unduh Rekap
                </button>
                @if ($canCreateProdukHukum)
                    <button type="button" @click="openCreateModal = true" aria-haspopup="dialog"
                        class="statistics-dashboard__button statistics-dashboard__button--primary">
                        @include('layouts.sidebar-icon', ['icon' => 'plus', 'iconClass' => 'h-4 w-4'])
                        Tambah Produk Hukum
                    </button>
                @endif
            </div>
        </header>

        @if (session('success'))
            <p class="produk-hukum-notice produk-hukum-notice--success" role="status">
                @include('layouts.sidebar-icon', ['icon' => 'check', 'iconClass' => 'h-5 w-5'])
                {{ session('success') }}
            </p>
        @endif
        @if (session('error'))
            <p class="produk-hukum-notice produk-hukum-notice--error" role="alert">
                @include('layouts.sidebar-icon', ['icon' => 'inactive', 'iconClass' => 'h-5 w-5'])
                {{ session('error') }}
            </p>
        @endif

        <section aria-labelledby="statistik-peraturan-title" class="produk-hukum-summary" data-produk-hukum-summary>
            <div class="produk-hukum-section-heading">
                <h2 id="statistik-peraturan-title">Statistik Peraturan</h2>
                <p>Seluruh koleksi sebelum filter diterapkan.</p>
            </div>
            <dl class="statistics-dashboard__metrics produk-hukum-summary-cards" data-statistics-reveal>
                @foreach (['total' => 'Total Produk Hukum', ...$statusOptions] as $status => $label)
                    @php
                        $totalCard = $status === 'total';
                        $count = $totalCard ? $collectionTotal : $statusStatistics[$status];
                        $icon = match ($status) {
                            'total' => 'archive',
                            'berlaku' => 'check',
                            'tidak_berlaku' => 'inactive',
                            default => 'document',
                        };
                    @endphp
                    <div @class([
                        'statistics-dashboard__surface produk-hukum-summary-card',
                        'statistics-dashboard__hero' => $totalCard,
                        'statistics-dashboard__metric' => ! $totalCard,
                    ]) data-summary-status="{{ $status }}">
                        <div class="produk-hukum-summary-copy">
                            <dt>{{ $label }}</dt>
                            <dd class="statistics-dashboard__number produk-hukum-summary-value"
                                data-statistics-number="{{ $status }}" data-statistics-value="{{ $count }}"
                                data-statistics-label="{{ $number($count) }}" data-statistics-precision="0">
                                <span aria-hidden="true" data-statistics-number-text>{{ $number($count) }}</span>
                                <span class="sr-only">{{ $number($count) }}</span>
                            </dd>
                        </div>
                        <span class="statistics-dashboard__metric-icon produk-hukum-summary-icon">
                            @include('layouts.sidebar-icon', ['icon' => $icon, 'iconClass' => 'h-5 w-5'])
                        </span>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="statistics-dashboard__surface produk-hukum-repository" aria-labelledby="produk-hukum-results-title">
            <div class="produk-hukum-repository-top">
                <div class="produk-hukum-repository-heading">
                    <div class="produk-hukum-panel-heading">
                        <span class="statistics-dashboard__icon">
                            @include('layouts.sidebar-icon', ['icon' => 'archive', 'iconClass' => 'h-5 w-5'])
                        </span>
                        <h2 id="produk-hukum-results-title">Daftar Peraturan</h2>
                    </div>
                    <p class="produk-hukum-result-count">
                        <strong>{{ $number($produkHukums->total()) }}</strong> {{ $filterCount ? 'hasil' : 'dokumen' }}
                    </p>
                </div>

                @if ($errors->filters->any())
                    <p class="produk-hukum-notice produk-hukum-notice--error" role="alert">{{ $errors->filters->first() }}</p>
                @endif

                <form method="GET" action="{{ route('produk-hukum.index') }}" class="produk-hukum-toolbar" aria-label="Cari dan filter peraturan">
                    <div class="produk-hukum-search">
                        <label class="sr-only" for="produk-hukum-keyword">Cari peraturan</label>
                        @include('layouts.sidebar-icon', ['icon' => 'search', 'iconClass' => 'produk-hukum-search-icon'])
                        <input id="produk-hukum-keyword" type="search" name="keyword" value="{{ request('keyword') }}"
                            placeholder="Cari judul, nomor, atau subjek peraturan...">
                    </div>

                    <details open class="statistics-dashboard__filter-card produk-hukum-filters"
                        x-init="if (!@js($filterPanelOpen) && matchMedia('(max-width: 640px)').matches) $el.open = false">
                        <summary>
                            @include('layouts.sidebar-icon', ['icon' => 'filter', 'iconClass' => 'h-4 w-4'])
                            <span>Filter</span>
                            @if ($filterCount)
                                <span class="statistics-dashboard__active-filters">{{ $filterCount }} aktif</span>
                            @endif
                            @include('layouts.sidebar-icon', ['icon' => 'chevron', 'iconClass' => 'statistics-dashboard__filter-chevron h-4 w-4'])
                        </summary>
                        <div class="statistics-dashboard__filters produk-hukum-filter-grid">
                            <label>
                                Bidang
                                <select name="bidang_pengaturan">
                                    <option value="">Semua Bidang</option>
                                    @foreach ($bidangOptions as $bidang)
                                        <option value="{{ $bidang }}" @selected(request('bidang_pengaturan') === $bidang)>{{ $bidang }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>
                                Jenis
                                <select name="jenis_bentuk_peraturan">
                                    <option value="">Semua Jenis</option>
                                    @foreach ($jenisOptions as $jenis)
                                        <option value="{{ $jenis->nama }}" @selected(request('jenis_bentuk_peraturan') === $jenis->nama)>
                                            {{ $jenis->singkatan ? $jenis->nama . ' (' . $jenis->singkatan . ')' : $jenis->nama }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>
                                Tahun
                                <select name="tahun_peraturan">
                                    <option value="">Semua Tahun</option>
                                    @foreach ($tahunOptions as $tahun)
                                        <option value="{{ $tahun }}" @selected((string) request('tahun_peraturan') === (string) $tahun)>{{ $tahun }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label for="filter-status-peraturan">
                                Status Peraturan
                                <select id="filter-status-peraturan" name="status_peraturan">
                                    <option value="">Semua Status</option>
                                    @foreach ($statusOptions as $status => $label)
                                        <option value="{{ $status }}" @selected(request('status_peraturan') === $status)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                    </details>

                    <div class="produk-hukum-filter-actions">
                        <a href="{{ route('produk-hukum.index') }}" class="statistics-dashboard__button">Reset</a>
                        <button type="submit" class="statistics-dashboard__button statistics-dashboard__button--primary">Terapkan</button>
                    </div>
                </form>
            </div>

            @include('layouts.produk-hukum.table')
        </section>

        @include('layouts.produk-hukum.report-modal')

        @if ($canCreateProdukHukum)
            <dialog id="produk-hukum-create" class="produk-hukum-create-dialog" aria-labelledby="produk-hukum-create-title"
                x-effect="if (openCreateModal && !$el.open) $el.showModal(); else if (!openCreateModal && $el.open) $el.close()"
                @close="openCreateModal = false" @click.self="openCreateModal = false">
                <div>
                    <div class="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                        <div>
                            <h2 id="produk-hukum-create-title" class="text-2xl font-bold text-slate-800">Tambah Produk Hukum</h2>
                        </div>

                        <button type="button" autofocus @click="openCreateModal = false" aria-label="Tutup formulir"
                            class="rounded-xl p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                            @include('layouts.sidebar-icon', ['icon' => 'close', 'iconClass' => 'h-5 w-5'])
                        </button>
                    </div>

                    <form method="POST" action="{{ route('produk-hukum.store') }}" enctype="multipart/form-data" class="px-6 py-6">
                        @csrf

                        @if ($errors->any())
                            <div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                                <p class="font-semibold">Data belum bisa disimpan.</p>
                                <ul class="mt-2 list-disc pl-5">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="grid gap-5 lg:grid-cols-3">
                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Kode Produk Hukum</label>
                                <input type="text" name="kode_produk_hukum" value="{{ old('kode_produk_hukum') }}"
                                    placeholder="Otomatis jika kosong"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Jenis/Bentuk Peraturan</label>
                                <select name="jenis_bentuk_peraturan" x-model="selectedJenis"
                                    @change="singkatanPeraturan = jenisSingkatan[selectedJenis] ?? ''"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih Jenis/Bentuk Peraturan</option>
                                    @foreach ($jenisOptions as $jenis)
                                        @php
                                            $jenisLabel = $jenis->singkatan
                                                ? $jenis->nama . ' (' . $jenis->singkatan . ')'
                                                : $jenis->nama;
                                        @endphp
                                        <option value="{{ $jenis->nama }}" @selected(old('jenis_bentuk_peraturan') === $jenis->nama)>{{ $jenisLabel }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Nomor Peraturan/Keputusan</label>
                                <input type="text" name="nomor_peraturan_keputusan" value="{{ old('nomor_peraturan_keputusan') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div class="lg:col-span-3">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Judul</label>
                                <textarea name="judul" rows="2" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('judul') }}</textarea>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Tahun Peraturan</label>
                                <input type="number" name="tahun_peraturan" value="{{ old('tahun_peraturan') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Singkatan Peraturan</label>
                                <input type="text" name="singkatan_peraturan" x-model="singkatanPeraturan"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Tanggal Penetapan</label>
                                <input type="date" name="tanggal_penetapan" value="{{ old('tanggal_penetapan') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Tanggal Diundangkan</label>
                                <input type="date" name="tanggal_diundangkan" value="{{ old('tanggal_diundangkan') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Sumber LN/TBN</label>
                                <input type="text" name="sumber_ln_tbn" value="{{ old('sumber_ln_tbn') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Sumber TLN/TBN</label>
                                <input type="text" name="sumber_tln_tbn" value="{{ old('sumber_tln_tbn') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Bidang Pengaturan</label>
                                <input type="text" name="bidang_pengaturan" value="{{ old('bidang_pengaturan') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Status Peraturan</label>
                                <select name="status_peraturan" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="draft" @selected(old('status_peraturan') === 'draft')>Draf</option>
                                    <option value="berlaku" @selected(old('status_peraturan', 'berlaku') === 'berlaku')>Berlaku</option>
                                    <option value="tidak_berlaku" @selected(old('status_peraturan') === 'tidak_berlaku')>Tidak Berlaku</option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Sifat Dokumen</label>
                                <select name="sifat_dokumen" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="publik" @selected(old('sifat_dokumen', 'publik') === 'publik')>Publik</option>
                                    <option value="rahasia" @selected(old('sifat_dokumen') === 'rahasia')>Rahasia</option>
                                </select>
                            </div>

                            <div class="lg:col-span-3">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Subjek</label>
                                <textarea name="subjek" rows="2"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('subjek') }}</textarea>
                            </div>

                            <div class="lg:col-span-3">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Abstrak</label>
                                <textarea name="abstrak" rows="3"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('abstrak') }}</textarea>
                            </div>

                            <div class="lg:col-span-3">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Keterangan</label>
                                <textarea name="keterangan" rows="2"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('keterangan') }}</textarea>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Bentuk File</label>
                                <select name="bentuk_file" x-model="fileMode" required
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="file">Upload File</option>
                                    <option value="link">Link</option>
                                </select>
                            </div>

                            <div class="lg:col-span-2" x-show="fileMode === 'file'">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">File Produk Hukum</label>
                                <input type="file" name="files[]" multiple :disabled="fileMode !== 'file'"
                                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <p class="mt-1 text-xs text-slate-500">Opsional. PDF, Word, Excel, JPG, PNG. Maksimal 10 MB per file.</p>
                            </div>

                            <div x-show="fileMode === 'link'">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Nama Link</label>
                                <input type="text" name="nama_link_file" value="{{ old('nama_link_file') }}" :disabled="fileMode !== 'link'"
                                    placeholder="Contoh: Dokumen JDIH"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div x-show="fileMode === 'link'">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Link Produk Hukum</label>
                                <input type="url" name="link_file" value="{{ old('link_file') }}" :disabled="fileMode !== 'link'"
                                    placeholder="https://..."
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Jenis File</label>
                                <input type="text" name="jenis_file" value="{{ old('jenis_file', 'lampiran') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div class="lg:col-span-3">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Muatan Substansial</label>
                                <textarea name="muatan_substansial" rows="3"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('muatan_substansial') }}</textarea>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Jenis Relasi</label>
                                <select name="jenis_relasi" x-model="relationMode"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Tidak ada relasi</option>
                                    <option value="mencabut" @selected(old('jenis_relasi') === 'mencabut')>Mencabut</option>
                                    <option value="dicabut_oleh" @selected(old('jenis_relasi') === 'dicabut_oleh')>Dicabut Oleh</option>
                                    <option value="mengubah" @selected(old('jenis_relasi') === 'mengubah')>Mengubah</option>
                                    <option value="diubah_oleh" @selected(old('jenis_relasi') === 'diubah_oleh')>Diubah Oleh</option>
                                    <option value="terkait" @selected(old('jenis_relasi') === 'terkait')>Terkait</option>
                                </select>
                            </div>

                            <div class="lg:col-span-2" x-show="relationMode !== ''" style="display: none;">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Cari Produk Hukum yang Sudah Tersimpan</label>
                                <input type="search" x-model="relatedSearch" placeholder="Cari kode, nomor, tahun, atau judul"
                                    class="mb-2 w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <select name="produk_hukum_terkait_id" x-model="relatedProductId"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                    <option value="">Pilih produk hukum jika sudah tersedia</option>
                                    <template x-for="option in filteredRelatedOptions()" :key="option.id">
                                        <option :value="option.id" x-text="option.label"></option>
                                    </template>
                                </select>
                                <p class="mt-1 text-xs text-slate-500">Jika belum ada di database, isi nomor dan judul terkait secara manual.</p>
                            </div>

                            <div x-show="relationMode !== ''" style="display: none;">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Nomor Produk Hukum Terkait</label>
                                <input type="text" name="nomor_produk_hukum_terkait" value="{{ old('nomor_produk_hukum_terkait') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div class="lg:col-span-2" x-show="relationMode !== ''" style="display: none;">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Judul Terkait</label>
                                <input type="text" name="judul_terkait" value="{{ old('judul_terkait') }}"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            </div>

                            <div class="lg:col-span-3" x-show="relationMode !== ''" style="display: none;">
                                <label class="mb-2 block text-sm font-semibold text-slate-700">Keterangan Relasi</label>
                                <textarea name="keterangan_relasi" rows="2"
                                    class="w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('keterangan_relasi') }}</textarea>
                            </div>
                        </div>

                        <div class="mt-8 flex justify-end gap-3 border-t border-slate-100 pt-5">
                            <button type="button" @click="openCreateModal = false"
                                class="statistics-dashboard__button">
                                Batal
                            </button>

                            <button type="submit"
                                class="statistics-dashboard__button statistics-dashboard__button--primary">
                                Simpan Produk Hukum
                            </button>
                        </div>
                    </form>
                </div>
            </dialog>
        @endif
    </div>
</x-app-layout>
