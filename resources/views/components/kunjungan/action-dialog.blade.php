@props(['id', 'title', 'description' => null])

<dialog class="workflow-drawer" id="{{ $id }}" aria-labelledby="{{ $id }}-title"
    @if ($description) aria-describedby="{{ $id }}-description" @endif {{ $attributes }}>
    <div class="workflow-drawer-inner">
        <div class="workflow-drawer-heading">
            <h2 id="{{ $id }}-title">{{ $title }}</h2>
            <button type="button" class="workspace-close" data-dialog-close aria-label="Tutup panel">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <div class="workflow-drawer-body">
            @if ($description)
                <p id="{{ $id }}-description">{{ $description }}</p>
            @endif
            {{ $slot }}
        </div>
    </div>
</dialog>
