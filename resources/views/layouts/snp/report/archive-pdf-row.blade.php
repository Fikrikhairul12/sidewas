@php
    $record = $archiveRow['record'];
    $labelKey = 'arsip-'.$record->id.'-'.($archiveRow['butir']['key'] ?? 'surat');
    $letterValues = \App\Services\SnpReportColumns::values($record, $letterOptions ?? []);
@endphp
<tr data-report-butir="{{ $labelKey }}" class="butir-start butir-end">
    @foreach ($fields as $field)
        <td>
            @if ($field === 'jumlah_butir')
                @if ($archiveRow['first']){{ $letterValues[$field] }}@endif
            @elseif (isset($letterValues[$field]))
                <div class="pre-line">{{ $letterValues[$field] }}</div>
                @if ($field === 'surat' && !($letterOnly ?? false))<div class="muted">{{ \App\Models\SnpArsip::TAG }}</div>@endif
            @elseif ($field === 'id_butir')
                <div class="report-butir-label" data-snp-butir-label="{{ $labelKey }}" data-snp-show-first="1">
                    {{ $archiveRow['id'] }}
                    <div class="report-continuation" data-snp-continuation>Lanjutan</div>
                </div>
            @elseif ($field === 'isi_butir')
                @unless (in_array('id_butir', $fields, true))
                    <div class="report-butir-label" data-snp-butir-label="{{ $labelKey }}" data-snp-show-first="0">
                        {{ $archiveRow['id'] }}
                        <div class="report-continuation" data-snp-continuation>Lanjutan</div>
                    </div>
                @endunless
                <x-rich-content data-report-rich :content="$archiveRow['butir']['butir_snp'] ?? null" />
            @else
                @forelse ($archiveRow['sections'][$field] ?? [] as $section)
                    <div class="entry-block">
                        @if ($section['label'])<div class="entry-title">{{ $section['label'] }}</div>@endif
                        @if (isset($section['url']))
                            <a href="{{ $section['url'] }}">{{ $section['content'] }}</a>
                        @else
                            <x-rich-content data-report-rich :content="$section['content']" />
                        @endif
                    </div>
                @empty
                    -
                @endforelse
            @endif
        </td>
    @endforeach
</tr>
