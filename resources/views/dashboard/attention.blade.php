<section aria-labelledby="tindak-lanjut-perhatian-heading" class="statistics-dashboard__surface statistics-dashboard__attention-panel" data-statistics-reveal>
    <header class="statistics-dashboard__chart-heading" data-statistics-trigger>
        <div>
            <h2 id="tindak-lanjut-perhatian-heading">Tindak Lanjut yang Perlu Perhatian</h2>
            <p>Pantau butir pengawasan yang membutuhkan perhatian dan tindak lanjut.</p>
        </div>
    </header>
    @if ($attentionRows->isEmpty())
        <p class="statistics-dashboard__empty" data-statistics-attention>Belum ada data yang perlu perhatian.</p>
    @else
        <ul class="statistics-dashboard__urgency-summary" aria-label="Tenggat butir yang ditampilkan">
            <li><strong>@include('dashboard.number', ['counter' => 'attention:total', 'value' => $attentionRows->count()])</strong> butir ditampilkan</li>
            <li data-deadline="overdue"><strong>@include('dashboard.number', ['counter' => 'attention:overdue', 'value' => $attentionRows->where('deadline_state', 'overdue')->count()])</strong> lewat tenggat</li>
            <li data-deadline="soon"><strong>@include('dashboard.number', ['counter' => 'attention:soon', 'value' => $attentionRows->where('deadline_state', 'soon')->count()])</strong> mendekati tenggat</li>
        </ul>
        <div class="statistics-dashboard__attention" data-statistics-attention>
            <table role="table" aria-labelledby="tindak-lanjut-perhatian-heading">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Modul</th>
                        <th scope="col" role="columnheader">Nomor surat</th>
                        <th scope="col" role="columnheader">Butir</th>
                        <th scope="col" role="columnheader">Status</th>
                        <th scope="col" role="columnheader">Jatuh tempo</th>
                        <th scope="col" role="columnheader">Aksi</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($attentionRows as $row)
                        <tr role="row" data-attention-module="{{ $row['type_code'] }}">
                            <td role="cell" class="statistics-dashboard__attention-module">
                                <span class="statistics-dashboard__module-badge">{{ $row['jenis'] }}</span>
                            </td>
                            <td role="cell">
                                <span class="statistics-dashboard__attention-label" aria-hidden="true">Nomor surat</span>
                                <p class="statistics-dashboard__attention-number">{{ $row['id'] }}</p>
                                <p class="statistics-dashboard__attention-subject">{{ $row['perihal'] }}</p>
                            </td>
                            <td role="cell">
                                <span class="statistics-dashboard__attention-label" aria-hidden="true">Butir</span>
                                {{ $row['butir'] }}
                            </td>
                            <td role="cell">
                                <span class="statistics-dashboard__attention-label" aria-hidden="true">Status</span>
                                <span class="statistics-dashboard__status-tag" style="--status-color: {{ $row['status_color'] }}">{{ $row['status'] }}</span>
                            </td>
                            <td role="cell" data-deadline="{{ $row['deadline_state'] }}">
                                <span class="statistics-dashboard__attention-label" aria-hidden="true">Jatuh tempo</span>
                                @if ($row['deadline_date'])
                                    <time datetime="{{ $row['deadline_date'] }}">{{ $row['jatuh_tempo'] }}</time>
                                    @if ($row['deadline_state'] === 'overdue')
                                        <small>Lewat tenggat</small>
                                    @elseif ($row['deadline_state'] === 'soon')
                                        <small>Mendekati tenggat</small>
                                    @endif
                                @else
                                    <span class="statistics-dashboard__attention-subject">Belum ditetapkan</span>
                                @endif
                            </td>
                            <td role="cell" class="statistics-dashboard__attention-action">
                                @if ($row['reminder_gmail_url'])
                                    <a href="{{ $row['reminder_gmail_url'] }}" target="_blank" rel="noopener"
                                        class="statistics-dashboard__button statistics-dashboard__reminder"
                                        title="Buka draf pengingat untuk {{ implode(', ', $row['reminder_recipients']) }}">
                                        @include('layouts.sidebar-icon', ['icon' => 'bell', 'iconClass' => 'h-4 w-4'])
                                        Pengingat
                                    </a>
                                @else
                                    <button type="button" disabled class="statistics-dashboard__button statistics-dashboard__reminder"
                                        title="Belum ada email PIC aktif untuk butir ini.">
                                        @include('layouts.sidebar-icon', ['icon' => 'bell', 'iconClass' => 'h-4 w-4'])
                                        Pengingat
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
