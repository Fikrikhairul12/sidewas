<x-app-layout>
    @php
        $isLetterWorkflow = $selectedWorkflow === 'surat';
        $unit = $isLetterWorkflow ? 'surat' : 'butir';
        $totalField = $isLetterWorkflow ? 'total_surat' : 'total_butir';
        $statusField = $isLetterWorkflow ? 'status_surat' : 'status_butir';
        $tabFilters = array_filter([
            'interval_bulan' => $filters['interval_bulan'] === 'all' ? null : $filters['interval_bulan'],
            'unit_kerja_id' => $filters['unit_kerja_id'],
        ]);
        $groupFilters = ['alur' => $selectedWorkflow] + $tabFilters;
        $statisticFilters = $groupFilters + array_filter(['status' => $filters['status'], 'jenis_rapat' => $filters['jenis_rapat']]);
    @endphp

    <div class="statistics-dashboard mx-auto w-full min-w-0 max-w-[1500px] space-y-5">
        <section class="statistics-dashboard__surface statistics-dashboard__header px-5 py-5 sm:px-7 sm:py-6">
            <h1 class="text-2xl font-bold leading-tight text-slate-900 sm:text-3xl">Statistik Pengawasan</h1>
            <p class="mt-2 text-sm text-slate-600">Pantau tindak lanjut dan aktivitas di setiap modul yang dapat Anda akses.</p>

            @if ($workflows->count() > 1)
                <nav aria-label="Alur pengawasan" class="statistics-dashboard__workflow-links mt-5 grid gap-2">
                    @foreach ($workflows as $code => $types)
                        <a href="{{ route('dashboard', $code === $selectedWorkflow ? $statisticFilters : ['alur' => $code] + $tabFilters) }}"
                            class="statistics-dashboard__workflow-link min-w-0"
                            @if ($code === $selectedWorkflow) aria-current="page" @endif>
                            <span class="block text-sm font-bold">{{ $types->join(', ', $types->count() > 2 ? ', dan ' : ' dan ') }}</span>
                            <span class="mt-1 block text-xs font-medium text-slate-600">{{ $code === 'surat' ? 'Status surat' : 'Status tindak lanjut per butir' }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif
        </section>

        @if ($selectedWorkflow === null)
            <p class="statistics-dashboard__surface p-8 text-center text-sm text-slate-600">Belum ada modul yang dapat Anda akses.</p>
        @else
            <form method="GET" action="{{ route('dashboard') }}" aria-label="Filter statistik"
                class="statistics-dashboard__surface statistics-dashboard__filters grid items-end gap-x-4 gap-y-3 p-4 sm:px-5">
                <input type="hidden" name="alur" value="{{ $selectedWorkflow }}">

                <label class="block min-w-0 text-xs font-semibold text-slate-700">
                    Modul
                    <select name="jenis_rapat" class="statistics-dashboard__select">
                        <option value="">Semua modul</option>
                        @foreach ($workflowTypes as $code => $label)
                            <option value="{{ $code }}" @selected($filters['jenis_rapat'] === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block min-w-0 text-xs font-semibold text-slate-700">
                    Bulan surat
                    <select name="interval_bulan" class="statistics-dashboard__select">
                        @foreach ($intervalOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['interval_bulan'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block min-w-0 text-xs font-semibold text-slate-700">
                    {{ $isLetterWorkflow ? 'Status surat' : 'Status butir' }}
                    <select name="status" class="statistics-dashboard__select">
                        <option value="">Semua status</option>
                        @foreach ($statusFilterOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block min-w-0 text-xs font-semibold text-slate-700">
                    Unit kerja
                    <select name="unit_kerja_id" class="statistics-dashboard__select">
                        <option value="">Semua unit</option>
                        @foreach ($unitKerjas as $unitKerja)
                            <option value="{{ $unitKerja->id }}" @selected((int) $filters['unit_kerja_id'] === $unitKerja->id)>
                                {{ $unitKerja->kode_unit }} - {{ $unitKerja->nama_unit }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <div class="statistics-dashboard__filter-actions flex gap-2">
                    <a href="{{ route('dashboard', ['alur' => $selectedWorkflow]) }}"
                        class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Reset</a>
                    <button type="submit"
                        class="inline-flex min-h-10 flex-1 items-center justify-center rounded-lg bg-sidewas-blue px-4 text-sm font-semibold text-white transition hover:bg-blue-800">Terapkan</button>
                </div>
            </form>

            <section aria-label="Ringkasan per modul" class="statistics-dashboard__summaries grid gap-3">
                @foreach ($moduleStats as $code => $module)
                    <article class="statistics-dashboard__surface min-w-0 px-5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <h2 class="text-base font-bold text-slate-900">{{ $module['label'] }}</h2>
                            @if ($filters['jenis_rapat'] === '' && $workflowTypes->count() > 1)
                                <a href="{{ route('dashboard', array_replace($statisticFilters, ['jenis_rapat' => $code])) }}"
                                    aria-label="Lihat statistik modul {{ $module['label'] }}"
                                    class="rounded text-xs font-semibold text-sidewas-blue hover:underline">Lihat modul <span aria-hidden="true">→</span></a>
                            @elseif ($workflowTypes->count() > 1)
                                <a href="{{ route('dashboard', $groupFilters + array_filter(['status' => $filters['status']])) }}"
                                    class="rounded text-xs font-semibold text-sidewas-blue hover:underline">Semua modul</a>
                            @endif
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1">
                            <p class="text-2xl font-bold tabular-nums text-slate-900">{{ number_format($module[$totalField], 0, ',', '.') }} {{ $unit }}</p>
                            @if ($module[$totalField] > 0)
                                <p @class([
                                    'whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums',
                                    'bg-emerald-50 text-emerald-800' => $module['progress'] > 0,
                                    'bg-slate-100 text-slate-600' => $module['progress'] <= 0,
                                ])>{{ number_format($module['progress'], 1, ',', '.') }}% {{ $isLetterWorkflow ? 'Close' : 'selesai tuntas' }}</p>
                            @endif
                        </div>
                        <p class="mt-1 text-xs text-slate-600">{{ number_format($module[$isLetterWorkflow ? 'total_butir' : 'total_surat'], 0, ',', '.') }} {{ $isLetterWorkflow ? 'butir' : 'surat' }} tercatat</p>
                    </article>
                @endforeach
            </section>

            <div class="statistics-dashboard__middle grid items-start gap-5">
                <section aria-labelledby="statistik-distribusi-heading" class="statistics-dashboard__surface min-w-0 p-5">
                    <h2 id="statistik-distribusi-heading" class="text-lg font-bold text-slate-900">Distribusi Status {{ $isLetterWorkflow ? 'Surat' : 'Butir' }}</h2>

                    @if ($statusDistribution->isEmpty())
                        <p class="mt-4 rounded-lg bg-slate-50 px-4 py-7 text-center text-sm text-slate-600">Belum ada {{ $unit }} yang cocok dengan filter.</p>
                    @else
                        @php
                            $maxTotal = $moduleStats->max($totalField);
                            $maxTotalLabel = number_format($maxTotal, 0, ',', '.');
                        @endphp
                        <div class="mt-4 space-y-2.5" aria-hidden="true" style="--dashboard-count-width: {{ strlen($maxTotalLabel) }}ch">
                            <div class="statistics-dashboard__chart-row">
                                <div class="col-start-2 flex justify-between border-b border-slate-200 pb-1 text-xs font-medium tabular-nums text-slate-500">
                                    <span>0</span><span>{{ $maxTotalLabel }} {{ $unit }}</span>
                                </div>
                            </div>
                            @foreach ($moduleStats as $code => $module)
                                @php $total = $module[$totalField]; @endphp
                                <div class="statistics-dashboard__chart-row" data-chart-module="{{ $code }}">
                                    <span class="text-xs font-semibold text-slate-700 sm:text-sm">{{ $module['label'] }}</span>
                                    <div class="h-5 overflow-hidden rounded-md bg-slate-100">
                                        @if ($total > 0)
                                            <div class="flex h-full overflow-hidden rounded-md" style="width: {{ 100 * $total / $maxTotal }}%">
                                                @foreach ($statusDistribution as $status => $config)
                                                    @php $count = $module[$statusField][$status] ?? 0; @endphp
                                                    @if ($count > 0)
                                                        <span style="width: {{ 100 * $count / $total }}%; background-color: {{ $config['color'] }}"
                                                            title="{{ $config['label'] }} · {{ number_format($count, 0, ',', '.') }} {{ $unit }}"></span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                    <span class="text-right text-xs font-bold tabular-nums text-slate-700 sm:text-sm">{{ number_format($total, 0, ',', '.') }}</span>
                                </div>
                            @endforeach
                        </div>

                        <table aria-label="Jumlah {{ $unit }} menurut status dan modul" class="statistics-dashboard__counts mt-5 w-full text-left text-xs sm:text-sm">
                            <thead class="border-y border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                                <tr>
                                    <th scope="col" class="px-2 py-2 sm:px-3">Status</th>
                                    @foreach ($moduleStats as $module)
                                        <th scope="col" class="px-2 py-2 text-center sm:px-3">{{ $module['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($statusDistribution as $status => $config)
                                    <tr>
                                        <th scope="row" class="px-2 py-2 font-medium text-slate-700 sm:px-3">
                                            <span class="flex items-start gap-2">
                                                <span aria-hidden="true" class="mt-1 h-2.5 w-2.5 shrink-0 rounded-sm" style="background-color: {{ $config['color'] }}"></span>
                                                {{ $config['label'] }}
                                            </span>
                                        </th>
                                        @foreach ($moduleStats as $module)
                                            @php $count = $module[$statusField][$status] ?? 0; @endphp
                                            <td @class([
                                                'px-2 py-2 text-center tabular-nums sm:px-3',
                                                'font-semibold text-slate-900' => $count > 0,
                                                'text-slate-500' => $count === 0,
                                            ])>{{ number_format($count, 0, ',', '.') }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                <section aria-labelledby="aktivitas-terbaru-heading" class="statistics-dashboard__surface min-w-0 p-5">
                    <h2 id="aktivitas-terbaru-heading" class="text-lg font-bold text-slate-900">Aktivitas Terbaru</h2>
                    <ul class="mt-2 divide-y divide-slate-100">
                        @forelse ($recentActivities as $activity)
                            @php $snpDescription = $snpActivityDescriptions[$activity->id] ?? null; @endphp
                            <li class="py-3 last:pb-0">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="rounded bg-blue-50 px-2 py-0.5 text-xs font-bold text-blue-800">{{ $workflowTypes->get($activity->type_code) }}</span>
                                    @if ($activity->created_at)
                                        <time class="text-xs tabular-nums text-slate-600" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d/m/Y H:i') }}</time>
                                    @endif
                                </div>
                                <p class="mt-1.5 break-words text-sm font-semibold text-slate-800">{{ $snpDescription ?? ($activity->description ?: str($activity->action ?? 'Aktivitas')->replace('_', ' ')->title()) }}</p>
                                @if ($snpDescription === null && $activity->user?->name)
                                    <p class="mt-1 text-xs text-slate-600">Oleh {{ $activity->user->name }}</p>
                                @endif
                            </li>
                        @empty
                            <li class="py-6 text-sm text-slate-600">Belum ada aktivitas terbaru.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            <section aria-labelledby="tindak-lanjut-perhatian-heading" class="statistics-dashboard__surface min-w-0">
                <div class="p-5">
                    <h2 id="tindak-lanjut-perhatian-heading" class="text-lg font-bold text-slate-900">Tindak Lanjut yang Perlu Perhatian</h2>
                </div>
                @if ($attentionRows->isEmpty())
                    <p class="border-t border-slate-100 px-5 py-6 text-sm text-slate-600">Belum ada data yang perlu perhatian.</p>
                @else
                    <div class="statistics-dashboard__attention overflow-hidden rounded-b-2xl">
                        <table role="table" aria-labelledby="tindak-lanjut-perhatian-heading" class="w-full border-t border-slate-200 text-left text-sm">
                            <thead role="rowgroup" class="whitespace-nowrap bg-slate-50 text-xs font-semibold text-slate-600">
                                <tr role="row">
                                    <th scope="col" role="columnheader" class="px-4 py-3 pl-5">Modul</th>
                                    <th scope="col" role="columnheader" class="px-4 py-3">Nomor surat</th>
                                    <th scope="col" role="columnheader" class="px-4 py-3">Butir</th>
                                    <th scope="col" role="columnheader" class="px-4 py-3">Status</th>
                                    <th scope="col" role="columnheader" class="px-4 py-3">Jatuh tempo</th>
                                    <th scope="col" role="columnheader" class="px-4 py-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup" class="divide-y divide-slate-100">
                                @foreach ($attentionRows as $row)
                                    <tr role="row">
                                        <td role="cell" class="statistics-dashboard__attention-module px-4 py-3 pl-5 font-semibold text-slate-800">{{ $row['jenis'] }}</td>
                                        <td role="cell" class="px-4 py-3">
                                            <span class="statistics-dashboard__attention-label" aria-hidden="true">Nomor surat</span>
                                            <p class="font-bold text-slate-900">{{ $row['id'] }}</p>
                                            <p class="mt-1 max-w-xs text-xs text-slate-600">{{ $row['perihal'] }}</p>
                                        </td>
                                        <td role="cell" class="px-4 py-3 font-medium text-slate-700">
                                            <span class="statistics-dashboard__attention-label" aria-hidden="true">Butir</span>
                                            {{ $row['butir'] }}
                                        </td>
                                        <td role="cell" class="px-4 py-3">
                                            <span class="statistics-dashboard__attention-label" aria-hidden="true">Status</span>
                                            <span class="statistics-dashboard__status-tag" data-status="{{ $row['status_code'] }}">{{ $row['status'] }}</span>
                                        </td>
                                        <td role="cell" class="px-4 py-3 text-xs">
                                            <span class="statistics-dashboard__attention-label" aria-hidden="true">Jatuh tempo</span>
                                            @if ($row['deadline_date'])
                                                <time datetime="{{ $row['deadline_date'] }}"
                                                    @class(['font-semibold tabular-nums', 'text-red-700' => $row['overdue'], 'text-slate-800' => !$row['overdue']])>{{ $row['jatuh_tempo'] }}</time>
                                                @if ($row['overdue'])
                                                    <span class="mt-1 block text-red-700">Lewat tenggat</span>
                                                @endif
                                            @else
                                                <span class="text-slate-500">Belum ditetapkan</span>
                                            @endif
                                        </td>
                                        <td role="cell" class="statistics-dashboard__attention-action px-4 py-3 pr-5">
                                            @if ($row['reminder_gmail_url'])
                                                <a href="{{ $row['reminder_gmail_url'] }}" target="_blank" rel="noopener"
                                                    class="inline-flex rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-bold text-blue-800 transition hover:bg-blue-100"
                                                    title="Buka draf pengingat untuk {{ implode(', ', $row['reminder_recipients']) }}">Pengingat</a>
                                            @else
                                                <button type="button" disabled
                                                    class="cursor-not-allowed rounded-lg bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-500"
                                                    title="Belum ada email PIC aktif untuk butir ini.">Pengingat</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-app-layout>
