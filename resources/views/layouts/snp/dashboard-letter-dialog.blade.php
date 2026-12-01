@php
    $letterGroups = collect($areas)->mapWithKeys(fn (array $row): array => ['area-'.$row['id'] => $row['letter_ids']]);
    foreach ($picGroups as $group => $rows) {
        foreach ($rows as $row) {
            $letterGroups->put($group.'-'.$row['id'], $row['letter_ids']);
        }
    }
    $letterData = $entries->map(function (array $entry): array {
        $record = $entry['record'];

        return [
            'number' => $record->nomor_surat,
            'subject' => $record->perihal_surat,
            'date' => $record->tanggal_surat?->locale('id')->translatedFormat('j M Y'),
            'url' => route('snp.perekaman', ['keyword' => $record->id_snp]),
        ];
    });
@endphp

<dialog class="snp-letter-dialog" id="snp-letter-dialog" aria-labelledby="snp-letter-dialog-title">
    <header>
        <div>
            <h2 id="snp-letter-dialog-title"></h2>
            <p class="snp-muted" data-snp-letter-count></p>
        </div>
        <form method="dialog">
            <button type="submit" aria-label="Tutup" autofocus>
                @include('layouts.sidebar-icon', ['icon' => 'close', 'iconClass' => 'h-5 w-5'])
            </button>
        </form>
    </header>
    <ol data-snp-letter-list></ol>
    <footer><a class="snp-record-link" data-snp-letter-detail>Detil TL SNP <span aria-hidden="true">›</span></a></footer>
</dialog>
<script type="application/json" id="snp-letter-data">{!! \Illuminate\Support\Js::encode(['groups' => $letterGroups, 'letters' => $letterData]) !!}</script>
