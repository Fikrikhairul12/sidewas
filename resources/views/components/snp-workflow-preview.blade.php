@props(['enabled' => true, 'expandable' => true, 'label' => null])

@if ($enabled)
    <div {{ $attributes->class(['snp-workflow-preview']) }} x-snp-content-preview>
        <div class="snp-workflow-preview__area">
            <div class="snp-workflow-preview__content">{{ $slot }}</div>
        </div>
        @if ($expandable)
            <button type="button" class="snp-workflow-preview__toggle" aria-expanded="false" hidden>
                <span data-preview-more>Baca lengkap{{ $label ? ' '.$label : '' }}</span>
                <span data-preview-less>Sembunyikan isi</span>
            </button>
        @endif
    </div>
@else
    {{ $slot }}
@endif
