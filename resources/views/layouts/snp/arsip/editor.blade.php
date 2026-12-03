<div class="archive-field" @snp-editor-change.stop="{{ $modelExpression }} = $event.detail">
    <span class="archive-field-label">{{ $label }}</span>
    <x-snp-butir-editor :name="null" :optional="true" :label="$label" :key-expression="$editorKey" :content-expression="$modelExpression"
        record-expression="form.uuid" upload-url-expression="uploadImageUrl" module="snp-arsip" />
</div>
