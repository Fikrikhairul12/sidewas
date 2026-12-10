@php
    $snpLayout = $module === 'snp';
    $isSnpResponse = $snpLayout && $type === \App\Enums\TahapProses::TanggapanAwal;
    $isSnpFollowUp = $snpLayout && $type === \App\Enums\TahapProses::TindakLanjut;
    $filterOptions = [
        'action' => route($indexRoute), 'pageSize' => $grouped ? $entries->perPage() : null, 'externalSearch' => $snpLayout,
        'statusOptions' => ['belum' => 'Belum Mengisi', 'sudah' => 'Sudah Mengisi'],
        'keywordPlaceholder' => 'Cari nomor surat, ID butir, perihal, atau isi butir...',
    ];
    if ($snpLayout) {
        $reader = request()->user();
        $readerUnitIds = $reader->isSuperAdmin() || $reader->hasRoleType('admin_snp') ? null : $reader->unitKerjaIds();
    }
    $suratGroups = match (true) {
        $grouped => $entries,
        $isSnpFollowUp => $entries->getCollection()->groupBy(fn (array $entry) => $entry['butir']->record->id)
            ->map(fn ($items): array => [
                'record' => $items->first()['butir']->record,
                'items' => $items,
                'butirCount' => $items->count(),
            ]),
        default => [['record' => null, 'items' => $entries]],
    };
@endphp

<x-app-layout :compact-header="true">
    <div x-data="isianUnitTahapPage()" @keydown.escape.window="createOpen = false; detailOpen = false; editOpen = false"
        @class(['snp-workflow snp-workflow--letters snp-isian-unit' => $snpLayout, 'space-y-6' => ! $snpLayout])
        @if ($snpLayout) @pageshow.window="createSaving = false; editSaving = false" @endif>
        @if ($snpLayout)
            <header class="snp-workflow-heading">
                <h1>{{ $typeLabel }} SNP</h1>
                @if ($isSnpFollowUp)
                    <div>Pilih butir untuk mengisi putaran aktif. Buka Detail untuk melihat riwayat atau mengedit isian.</div>
                @else
                    <div>Setiap unit mengisi satu tanggapan awal per butir. Gunakan Detail untuk melihat riwayat atau mengedit isian.</div>
                @endif
            </header>
        @else
        <div class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
            <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">{{ strtoupper($module) }}</p>
            <h1 class="mt-2 text-3xl font-bold text-slate-800">{{ $typeLabel }} {{ strtoupper($module) }}</h1>
            <p class="mt-2 text-sm text-slate-500">
                @if ($type === \App\Enums\TahapProses::TanggapanAwal)
                    Setiap unit mengisi tanggapan awal satu kali per butir. Perbaikan berikutnya dilakukan melalui Tindak Lanjut.
                @else
                    Setiap unit mengisi tindak lanjut baru pada putaran perbaikan yang aktif.
                @endif
                Edit isian melalui Detail.
            </p>
        </div>
        @endif

        @if (session('success'))
            <p role="status" @class([
                'snp-workflow-notice snp-workflow-notice--success' => $snpLayout,
                'rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-700' => ! $snpLayout,
            ]) @if ($snpLayout) data-snp-workflow-success @endif>{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" @class([
                'snp-workflow-notice snp-workflow-notice--error' => $snpLayout,
                'rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700' => ! $snpLayout,
            ]) @if ($snpLayout) data-snp-workflow-errors @endif>
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @unless ($snpLayout)
            @include('layouts.'.$module.'.partials.filter-lanjutan', $filterOptions)
        @endunless

        <x-snp-surat-list :paginator="$entries" :action="route($indexRoute)" :grouped="$snpLayout" :enhanced="$snpLayout"
            :page-by-letter="$grouped" :empty-message="$isSnpFollowUp ? 'Belum ada putaran Tindak Lanjut yang tersedia.' : null">
        @if ($snpLayout)
            <x-slot:filters>
                @include('layouts.snp.partials.filter-lanjutan', $filterOptions + ['embedded' => true])
            </x-slot:filters>
        @endif
        <div @class(['space-y-3' => $snpLayout, 'overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm' => ! $snpLayout])>
            @foreach ($suratGroups as $group)
            <x-snp-surat-card :group="$group" :open="request()->filled('keyword')" :workflow="$snpLayout">
            @if ($snpLayout)
                <x-slot:progress>
                    <x-snp-isian-unit-progress :items="$group['items']" :unit-ids="$readerUnitIds" :follow-up="$isSnpFollowUp" />
                </x-slot:progress>
            @endif
            <div @class(['min-w-0' => $snpLayout, 'overflow-x-auto' => ! $snpLayout])>
                <table @class(['snp-workflow-table snp-isian-unit__table' => $snpLayout, 'min-w-full divide-y divide-slate-200' => ! $snpLayout])>
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-600">
                        <tr>
                            <th scope="col" class="px-6 py-4">{{ $snpLayout ? 'Butir SNP' : 'Informasi Surat' }}</th>
                            @unless ($snpLayout)<th class="px-6 py-4">Butir</th>@endunless
                            <th scope="col" class="px-6 py-4">Isian Unit</th>
                            <th scope="col" class="px-6 py-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody @class(['divide-y divide-slate-200' => ! $snpLayout])>
                        @forelse ($group['items'] as $entry)
                            @php
                                $butir = $entry['butir'];
                                $state = $entry['state'];
                                $selectedStage = collect($state['history'])->firstWhere('is_current', true) ?? ($state['history'][0] ?? null);
                                $createPayload = \Illuminate\Support\Arr::except($state['detail'], ['stages']) + [
                                    'tahap_id' => $state['stage_id'],
                                    'post_url' => $type === \App\Enums\TahapProses::TanggapanAwal ? route($module.'.tanggapan.store', $butir) : route($module.'.tindak-lanjut.store'),
                                    'pics' => $state['available_pics']->map(fn ($pic) => ['id' => $pic->id, 'name' => $pic->unitKerja?->nama_unit ?? 'Unit #'.$pic->unit_kerja_id])->all(),
                                ];
                                if ($isSnpFollowUp) {
                                    $createPayload['round'] = $selectedStage['label'] ?? $typeLabel;
                                    $createPayload['deadline'] = $selectedStage['dates']['batas'] ?? null;
                                }
                            @endphp
                            <tr data-isian-butir="{{ $butir->id }}"
                                @if ($snpLayout)
                                    data-snp-butir-search="{{ $butir->id_butir_snp.' '.app(\App\Services\SnpButirContent::class)->plain($butir->butir_snp) }}"
                                    x-show="matchesButir($el)"
                                @endif>
                                <td class="px-6 py-5 align-top text-sm">
                                    @if ($snpLayout)
                                        <p class="snp-isian-unit__item-code">{{ $butir->id_butir_snp }}</p>
                                        @if ($isSnpFollowUp && $selectedStage)
                                            <div class="snp-isian-unit__round">
                                                <span>{{ $selectedStage['label'] }}</span>
                                                <span class="snp-workflow-badge" data-status="{{ $selectedStage['read_only'] ? 'arsip' : 'proses' }}">
                                                    {{ $selectedStage['is_closed'] ? 'Ditutup' : ($selectedStage['is_current'] ? 'Aktif' : 'Riwayat') }}
                                                </span>
                                            </div>
                                        @endif
                                        <x-snp-workflow-preview label="butir">
                                            <div class="snp-isian-unit__item-text snp-rich-content">{!! app(\App\Services\SnpButirContent::class)->html($butir->butir_snp ?: 'Belum ada isi butir.') !!}</div>
                                        </x-snp-workflow-preview>
                                    @else
                                        <p class="font-bold text-blue-700">{{ $butir->record->nomor_surat }}</p>
                                        <p class="mt-2 text-slate-500">{{ $butir->record->perihal_surat }}</p>
                                        <p class="mt-2 font-semibold">{{ \App\Enums\SuratStatus::labelFor($butir->record->status) }}</p>
                                    @endif
                                    @if (! $isSnpFollowUp || ! $selectedStage)
                                        <p @class(['mt-2 text-xs text-slate-500', 'snp-isian-unit__item-stage' => $snpLayout])>{{ $selectedStage['label'] ?? $typeLabel }}</p>
                                    @endif
                                    <x-surat-tenggat :record="$butir->record" :butir="$butir"
                                        :stage="$butir->record->tahapanProses->firstWhere('id', $state['stage_id'])"
                                        :show-label="! $snpLayout || ($isSnpFollowUp && ! $selectedStage)" />
                                    @if ($snpLayout && ($responseCount = count($selectedStage['items'] ?? [])))
                                        <p class="snp-isian-unit__item-history">{{ $responseCount }} isian tercatat</p>
                                    @endif
                                </td>
                                @unless ($snpLayout)
                                <td class="max-w-md px-6 py-5 align-top text-sm">
                                    <p class="mb-2 font-semibold">{{ $butir->{'id_butir_'.$module} }}</p>
                                    <x-butir-preview :content="$butir->{'butir_'.$module}" :butir-id="$butir->{'id_butir_'.$module}" :show-read-button="false" />
                                </td>
                                @endunless
                                <td class="px-6 py-5 align-top text-sm">
                                    @if ($snpLayout)
                                        <p class="snp-workflow-mobile-label">Isian Unit</p>
                                    @endif
                                    @forelse (collect($selectedStage['items'] ?? [])->take(2) as $item)
                                        <div @class(['mb-3', 'snp-isian-unit__unit' => $snpLayout])>
                                            <p class="font-semibold">{{ $item['unit_label'] }}</p>
                                            <p class="mt-1 text-slate-600">{{ \Illuminate\Support\Str::limit($item['isi'], 110) }}</p>
                                            @if ($item['not_compiled'])
                                                <p class="mt-1 text-xs text-amber-800">Tidak termasuk kompilasi</p>
                                            @endif
                                            @if ($item['late'])<p class="mt-1 text-xs font-semibold text-amber-800">Terlambat saat pengisian</p>@endif
                                        </div>
                                    @empty
                                        <p class="text-slate-500">{{ $isSnpResponse ? 'Belum ada tanggapan unit.' : 'Belum ada isian unit pada tahap ini.' }}</p>
                                    @endforelse
                                    @if ($state['closed'])
                                        <p class="mt-2 text-xs font-semibold text-blue-700">{{ $isSnpFollowUp ? 'Butir ditutup. Unit yang belum mengisi tahap terakhir dapat melengkapi.' : 'Close. Kelengkapan hanya untuk unit yang belum mengisi tahap terakhir.' }}</p>
                                    @endif
                                    @if ($state['needs_reconciliation'])
                                        <p class="mt-2 text-xs text-amber-800">Riwayat perlu rekonsiliasi sebelum pengisian.</p>
                                    @elseif (! $state['is_current'])
                                        <p class="mt-2 text-xs text-slate-500">{{ $isSnpFollowUp ? 'Riwayat terkunci. Pengisian mengikuti tahap aktif butir.' : 'Riwayat terkunci. Pengisian mengikuti tahap aktif surat.' }}</p>
                                    @endif
                                </td>
                                <td @class(['px-6 py-5 align-top', 'space-y-2' => ! $snpLayout])>
                                    @if ($snpLayout)<div class="snp-isian-unit__actions">@endif
                                    <button type="button" data-isian-detail="{{ $butir->id }}" @click="openDetail(@js($state['detail']))"
                                        @class(['snp-workflow-button snp-isian-unit__action snp-isian-unit__action--detail' => $snpLayout, 'rounded-xl bg-green-600 px-4 py-2 text-sm font-semibold text-white' => ! $snpLayout])>Detail</button>
                                    @if ($state['available_pics']->isNotEmpty())
                                        <button type="button" data-beri-isian="{{ $butir->id }}" @click="openCreate(@js($createPayload))"
                                            @class(['snp-workflow-button snp-isian-unit__action snp-isian-unit__action--create' => $snpLayout, 'rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white' => ! $snpLayout])>{{ $actionLabel }}</button>
                                    @endif
                                    @if ($snpLayout)</div>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $snpLayout ? 3 : 4 }}" class="px-6 py-10 text-center text-sm text-slate-500">
                                {{ $type === \App\Enums\TahapProses::TindakLanjut ? 'Belum ada putaran Tindak Lanjut yang tersedia.' : 'Belum ada butir yang tersedia.' }}
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </x-snp-surat-card>
            @endforeach
            @unless ($snpLayout)
                <div class="border-t border-slate-100 px-6 py-4">{{ $entries->links() }}</div>
            @endunless
        </div>
        </x-snp-surat-list>

        <div data-isian-create-modal x-show="createOpen" x-transition.opacity style="display: none;"
            @if ($snpLayout) x-snp-workflow-modal="createOpen" @endif
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8">
            <div @click.outside="createOpen = false" class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl"
                @if ($snpLayout) role="dialog" aria-modal="true" aria-labelledby="snp-create-response-title" @endif>
                <div class="flex items-start justify-between">
                    <h2 class="text-xl font-bold text-slate-800" @if ($snpLayout) id="snp-create-response-title" @endif>{{ $actionLabel }} {{ strtoupper($module) }}</h2>
                    <button type="button" @click="createOpen = false" class="rounded-lg px-3 py-1" aria-label="Tutup"
                        @if ($snpLayout) data-snp-modal-close @endif>✕</button>
                </div>
                <p class="mt-2 text-sm text-slate-500" x-text="createButir?.nomor_surat"></p>
                @if ($isSnpFollowUp)
                    <div class="snp-isian-unit__round-context" data-isian-round-context>
                        <p class="font-semibold" x-text="createButir?.round"></p>
                        <p x-text="createButir?.deadline ? 'Batas pengisian ' + createButir.deadline : 'Tanggal batas pengisian belum terverifikasi.'"></p>
                    </div>
                @endif
                <x-butir-preview class="mt-4" content-expression="createButir?.butir_content" id-expression="createButir?.butir_key" :expanded="true" :show-read-button="false" />
                <form method="POST" enctype="multipart/form-data" :action="createButir?.post_url" class="mt-5 space-y-4" data-isian-create
                    @if ($snpLayout)
                        @submit="createSaving = true; $dispatch('snp-surat-submitting')" :aria-busy="createSaving"
                    @endif>
                    @csrf
                    <input type="hidden" name="butir_id" :value="createButir?.butir_id">
                    <input type="hidden" name="tahap_id" :value="createButir?.tahap_id ?? ''">
                    <label class="block text-sm font-semibold text-slate-700">Unit Pengisi
                        <select name="butir_pic_id" required x-model="createData.butir_pic_id" class="mt-2 w-full rounded-xl border-slate-300">
                            <option value="">Pilih unit kerja</option>
                            <template x-for="pic in (createButir?.pics ?? [])" :key="pic.id"><option :value="pic.id" x-text="pic.name"></option></template>
                        </select>
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">{{ $typeLabel }}
                        <textarea name="isi" rows="5" required x-model="createData.isi" class="mt-2 w-full rounded-xl border-slate-300"></textarea>
                    </label>
                    @if ($module === 'snp')
                        <div @class(['grid gap-4 sm:grid-cols-2' => $isSnpResponse])>
                            <label class="block min-w-0 text-sm font-semibold text-slate-700">Nomor Surat dari Direksi
                                <input type="text" name="nomor_surat_direksi" maxlength="255" required
                                    x-model="createData.nomor_surat_direksi" class="mt-2 w-full rounded-xl border-slate-300">
                            </label>
                            @if ($isSnpResponse)
                                <label class="block min-w-0 text-sm font-semibold text-slate-700">Tanggal Surat dari Direksi
                                    <input type="date" name="tanggal_surat_direksi" required
                                        x-model="createData.tanggal_surat_direksi" class="mt-2 w-full min-w-0 rounded-xl border-slate-300">
                                </label>
                            @endif
                        </div>
                    @endif
                    <label class="block text-sm font-semibold text-slate-700">Deliverables
                        <textarea name="deliverables" rows="3" required x-model="createData.deliverables" class="mt-2 w-full rounded-xl border-slate-300"></textarea>
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">Dokumen Pendukung
                        <input type="file" name="dokumen" class="mt-2 w-full rounded-xl border border-slate-300 p-3 text-sm">
                    </label>
                    <p class="text-xs text-slate-500">PDF, Word, Excel, JPG, atau PNG. Maksimal 5 MB.</p>
                    @if ($isSnpResponse)
                        <label class="block text-sm font-semibold text-slate-700">Batas Waktu
                            <input type="date" name="batas_waktu" required
                                x-model="createData.batas_waktu" class="mt-2 w-full min-w-0 rounded-xl border-slate-300">
                        </label>
                    @endif
                    <div class="flex justify-end gap-3">
                        <button type="button" @click="createOpen = false" class="rounded-xl border px-4 py-2">Batal</button>
                        <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 font-semibold text-white"
                            @if ($snpLayout) :disabled="createSaving" x-text="createSaving ? 'Menyimpan…' : 'Simpan'" @endif>Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <div data-isian-detail-modal x-show="detailOpen" x-transition.opacity style="display: none;"
            @if ($snpLayout) x-snp-workflow-modal="detailOpen" @endif
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8">
            <div @click.outside="detailOpen = false" class="w-full max-w-6xl rounded-2xl bg-white p-6 shadow-2xl"
                @if ($snpLayout) role="dialog" :aria-modal="!editOpen" :inert="editOpen" aria-labelledby="snp-detail-response-title" @endif>
                <div class="flex items-start justify-between">
                    <div><h2 class="text-xl font-bold text-slate-800" @if ($snpLayout) id="snp-detail-response-title" @endif>Detail {{ $typeLabel }} {{ strtoupper($module) }}</h2><p class="mt-2 text-sm text-slate-500" x-text="detail?.nomor_surat"></p></div>
                    <button type="button" @click="detailOpen = false" class="rounded-lg px-3 py-1" aria-label="Tutup"
                        @if ($snpLayout) data-snp-modal-close @endif>✕</button>
                </div>
                <div class="mt-5 max-h-[70vh] space-y-5 overflow-y-auto">
                    <x-butir-preview content-expression="detail?.butir_content" id-expression="detail?.butir_key" :expanded="true" :show-read-button="false" />
                    <label class="block text-sm font-semibold text-slate-700">Tahap / Putaran
                        <select data-isian-stage x-model="stageIndex" @change="unitIndex = 0" class="mt-2 w-full max-w-full rounded-xl border-slate-300 sm:w-auto">
                            <template x-for="(stage, index) in (detail?.stages ?? [])" :key="stage.id ?? 'awal'">
                                <option :value="index" x-text="stage.label + (stage.is_closed ? '{{ $isSnpFollowUp ? ' (Ditutup)' : ' (Close)' }}' : (stage.is_current ? ' (Aktif)' : ' (Riwayat)'))"></option>
                            </template>
                        </select>
                    </label>
                    <p x-show="detail?.closed_label" class="rounded-xl bg-blue-50 p-3 text-sm text-blue-700">
                        <strong x-text="'Close: ' + (detail?.closed_label ?? '')"></strong>
                        <span class="block">Unit yang belum mengisi tahap terakhir dapat melengkapi tanpa mengubah keputusan.</span>
                    </p>
                    <p x-show="selectedStage?.read_only" data-isian-locked class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600">Isian yang sudah tersimpan pada tahap ini terkunci.</p>
                    <p x-show="selectedStage?.needs_reconciliation" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Identitas putaran lama perlu direkonsiliasi.</p>
                    <x-surat-tenggat-detail expression="selectedStage?.dates" />
                    @if ($module === 'snp')
                        <div x-show="selectedStage?.nomor_surat_direksi" class="text-sm">
                            <p class="font-semibold text-slate-600">Nomor Surat dari Direksi untuk Putaran</p>
                            <p class="break-words" x-text="selectedStage?.nomor_surat_direksi"></p>
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <template x-for="(item, index) in (selectedStage?.items ?? [])" :key="item.key">
                            <button type="button" @click="unitIndex = index" class="rounded-xl border px-4 py-2 text-sm" :class="Number(unitIndex) === index ? 'bg-blue-50 font-semibold' : 'bg-white'" x-text="item.unit_label"></button>
                        </template>
                    </div>
                    <template x-if="selectedItem">
                        <section class="space-y-4 break-words rounded-xl border border-slate-200 p-5">
                            <h3 class="font-bold text-blue-700" x-text="selectedItem.unit_label"></h3>
                            <p x-show="selectedItem.after_close" data-isian-after-close class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Setelah penutupan</p>
                            <p x-show="selectedItem.late" data-isian-late class="text-sm font-semibold text-amber-800" x-text="'Terlambat saat pengisian. Batas yang berlaku: ' + (selectedItem.deadline_when_submitted ?? '-') + ' 23.59 WIB.'"></p>
                            <p x-show="selectedItem.not_compiled" data-isian-not-compiled class="text-sm font-semibold text-amber-800">Tidak termasuk kompilasi</p>
                            <p x-show="selectedItem.changed_after_compilation" class="text-sm text-amber-800">Diubah setelah kompilasi</p>
                            <div><p class="text-sm font-semibold text-slate-600">{{ $typeLabel }}</p><p class="mt-2 whitespace-pre-line text-sm leading-relaxed" x-text="selectedItem.isi"></p></div>
                            @if ($module === 'snp')
                                <div x-show="selectedItem.nomor_surat_direksi || selectedItem.tanggal_surat_direksi" @class(['text-sm', 'grid gap-4 sm:grid-cols-2' => $isSnpResponse])>
                                    <div x-show="selectedItem.nomor_surat_direksi">
                                        <p class="font-semibold text-slate-600">Nomor Surat dari Direksi</p>
                                        <p x-text="selectedItem.nomor_surat_direksi"></p>
                                    </div>
                                    @if ($isSnpResponse)
                                        <div x-show="selectedItem.tanggal_surat_direksi">
                                            <p class="font-semibold text-slate-600">Tanggal Surat dari Direksi</p>
                                            <time :datetime="selectedItem.tanggal_surat_direksi" x-text="selectedItem.tanggal_surat_direksi?.split('-').reverse().join('/')"></time>
                                        </div>
                                    @endif
                                </div>
                            @endif
                            <div><p class="text-sm font-semibold text-slate-600">Deliverables</p><p class="mt-2 whitespace-pre-line text-sm leading-relaxed" x-text="selectedItem.deliverables"></p></div>
                            <p class="text-xs text-slate-500" x-text="'Diisi oleh ' + selectedItem.creator + ' pada ' + selectedItem.created_at"></p>
                            <p class="text-xs text-slate-500" x-text="'Terakhir diubah oleh ' + selectedItem.updater + ' pada ' + selectedItem.updated_at"></p>
                            <a x-show="selectedItem.document_url" :href="selectedItem.document_url" target="_blank" rel="noopener" class="inline-block rounded-xl border px-4 py-2 text-sm text-blue-700">Download Dokumen</a>
                            @if ($isSnpResponse)
                                <div x-show="selectedItem.batas_waktu" class="text-sm">
                                    <p class="font-semibold text-slate-600">Batas Waktu Tanggapan Unit</p>
                                    <time :datetime="selectedItem.batas_waktu" x-text="selectedItem.batas_waktu?.split('-').reverse().join('/')"></time>
                                </div>
                            @endif
                            <button x-show="selectedItem.can_edit" type="button" data-edit-via-detail @click="openEdit(selectedItem)" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Edit Isian</button>
                        </section>
                    </template>
                    <p x-show="!selectedItem" class="text-sm text-slate-500">Belum ada isian unit pada tahap ini.</p>
                    <p x-show="(selectedStage?.missing_units ?? []).length" class="text-sm text-slate-600" x-text="'Belum mengisi: ' + (selectedStage?.missing_units ?? []).join(', ')"></p>
                    <div class="flex items-center justify-between gap-3">
                        <button data-isian-unit-prev type="button" @click="moveUnit(-1)" :disabled="(selectedStage?.items ?? []).length < 2" class="rounded-xl border px-4 py-2 text-sm disabled:opacity-50">Unit Sebelumnya</button>
                        <span class="text-xs text-slate-500" x-text="selectedItem ? 'Isian ' + (Number(unitIndex) + 1) + ' dari ' + selectedStage.items.length : '0 isian'"></span>
                        <button data-isian-unit-next type="button" @click="moveUnit(1)" :disabled="(selectedStage?.items ?? []).length < 2" class="rounded-xl border px-4 py-2 text-sm disabled:opacity-50">Unit Berikutnya</button>
                    </div>
                </div>
            </div>
        </div>

        <div data-isian-edit-modal x-show="editOpen" x-transition.opacity style="display: none;"
            @if ($snpLayout) x-snp-workflow-modal="editOpen" @endif
            class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-slate-900/60 px-4 py-8">
            <div @click.outside="editOpen = false" class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl"
                @if ($snpLayout) role="dialog" aria-modal="true" aria-labelledby="snp-edit-response-title" @endif>
                <h2 class="text-xl font-bold text-slate-800" @if ($snpLayout) id="snp-edit-response-title" @endif>Edit {{ $typeLabel }} melalui Detail</h2>
                <p class="mt-2 text-sm text-slate-500" x-text="editEntry.unit_label"></p>
                @if ($isSnpFollowUp)
                    <p class="mt-1 text-sm font-medium text-slate-700" x-text="selectedStage?.label"></p>
                @endif
                <form data-isian-edit method="POST" enctype="multipart/form-data" :action="editEntry.update_url" class="mt-5 space-y-4"
                    @if ($snpLayout)
                        @submit="editSaving = true; $dispatch('snp-surat-submitting')" :aria-busy="editSaving"
                    @endif>
                    @csrf
                    @method('PATCH')
                    <label class="block text-sm font-semibold text-slate-700">Isi<textarea name="isi" rows="5" required x-model="editEntry.isi" class="mt-2 w-full rounded-xl border-slate-300"></textarea></label>
                    @if ($module === 'snp')
                        <div @class(['grid gap-4 sm:grid-cols-2' => $isSnpResponse])>
                            <label class="block min-w-0 text-sm font-semibold text-slate-700">Nomor Surat dari Direksi
                                <input type="text" name="nomor_surat_direksi" maxlength="255" :required="Boolean(selectedItem?.nomor_surat_direksi)"
                                    x-model="editEntry.nomor_surat_direksi" class="mt-2 w-full rounded-xl border-slate-300">
                            </label>
                            @if ($isSnpResponse)
                                <label class="block min-w-0 text-sm font-semibold text-slate-700">Tanggal Surat dari Direksi
                                    <input type="date" name="tanggal_surat_direksi" :required="Boolean(selectedItem?.tanggal_surat_direksi)"
                                        x-model="editEntry.tanggal_surat_direksi" class="mt-2 w-full min-w-0 rounded-xl border-slate-300">
                                </label>
                            @endif
                        </div>
                    @endif
                    <label class="block text-sm font-semibold text-slate-700">Deliverables<textarea name="deliverables" rows="3" required x-model="editEntry.deliverables" class="mt-2 w-full rounded-xl border-slate-300"></textarea></label>
                    <label class="block text-sm font-semibold text-slate-700">Dokumen Pengganti<input type="file" name="dokumen" class="mt-2 w-full rounded-xl border border-slate-300 p-3 text-sm"></label>
                    @if ($isSnpResponse)
                        <label class="block text-sm font-semibold text-slate-700">Batas Waktu
                            <input type="date" name="batas_waktu" :required="Boolean(selectedItem?.batas_waktu)"
                                x-model="editEntry.batas_waktu" class="mt-2 w-full min-w-0 rounded-xl border-slate-300">
                        </label>
                    @endif
                    <div class="flex justify-end gap-3">
                        <button type="button" @click="editOpen = false" class="rounded-xl border px-4 py-2"
                            @if ($snpLayout) data-snp-modal-close @endif>Batal</button>
                        <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 font-semibold text-white"
                            @if ($snpLayout) :disabled="editSaving" x-text="editSaving ? 'Menyimpan…' : 'Simpan Perubahan'" @endif>Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        function isianUnitTahapPage() {
            return {
                createOpen: false, detailOpen: false, editOpen: false, createSaving: false, editSaving: false,
                createButir: null, createData: {},
                detail: null, stageIndex: 0, unitIndex: 0, editEntry: {},
                get selectedStage() { return this.detail?.stages?.[Number(this.stageIndex)] ?? null; },
                get selectedItem() { return this.selectedStage?.items?.[Number(this.unitIndex)] ?? null; },
                openCreate(payload) {
                    this.createButir = payload;
                    const previous = @js(old());
                    const answers = String(previous.butir_id) === String(payload.butir_id)
                        && String(previous.tahap_id ?? '') === String(payload.tahap_id ?? '')
                        && payload.pics.some(pic => String(pic.id) === String(previous.butir_pic_id)) ? previous : {};
                    this.createData = {
                        butir_pic_id: String(answers.butir_pic_id ?? (payload.pics.length === 1 ? payload.pics[0].id : '')),
                        isi: answers.isi ?? '',
                        deliverables: answers.deliverables ?? '',
                        nomor_surat_direksi: answers.nomor_surat_direksi ?? '',
                        tanggal_surat_direksi: answers.tanggal_surat_direksi ?? '',
                        batas_waktu: answers.batas_waktu ?? '',
                    };
                    this.createOpen = true;
                },
                openDetail(payload) {
                    this.detail = payload;
                    const current = payload.stages.findIndex(stage => stage.is_current);
                    this.stageIndex = current < 0 ? 0 : current;
                    this.unitIndex = 0;
                    this.detailOpen = true;
                },
                moveUnit(offset) {
                    const count = this.selectedStage?.items?.length ?? 0;
                    if (count > 1) this.unitIndex = (Number(this.unitIndex) + offset + count) % count;
                },
                openEdit(item) {
                    if (!item?.can_edit) return;
                    this.editEntry = {...item};
                    this.editOpen = true;
                },
            };
        }
    </script>
</x-app-layout>
