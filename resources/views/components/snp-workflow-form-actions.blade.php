@props(['form', 'submit', 'submitExpression' => null])

<footer class="snp-workflow-dialog__footer">
    <button type="button" class="snp-workflow-button" @click="openModal = false">Batal</button>
    <button type="submit" form="{{ $form }}" class="snp-workflow-button snp-workflow-button--primary"
        @if ($submitExpression) x-text="{{ $submitExpression }}" @endif>{{ $submit }}</button>
</footer>
