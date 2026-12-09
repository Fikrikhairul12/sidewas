@props(['form', 'submit', 'submitExpression' => null, 'busyExpression' => null])

<footer class="snp-workflow-dialog__footer">
    <button type="button" class="snp-workflow-button" @click="openModal = false">Batal</button>
    <button type="submit" form="{{ $form }}" class="snp-workflow-button snp-workflow-button--primary"
        @if ($busyExpression) :disabled="{{ $busyExpression }}" :aria-busy="{{ $busyExpression }}" @endif
        @if ($submitExpression) x-text="{{ $submitExpression }}" @endif>{{ $submit }}</button>
</footer>
