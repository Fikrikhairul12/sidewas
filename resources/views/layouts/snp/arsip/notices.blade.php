@if (session('success'))
    <p class="archive-notice" role="status">{{ session('success') }}</p>
@endif
@if ($errors->any())
    <div role="alert" class="archive-notice archive-notice-error">
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
<div data-arsip-errors tabindex="-1" role="alert" class="archive-notice archive-notice-error" x-show="errors.length" style="display: none">
    <ul>
        <template x-for="(error, index) in errors" :key="index">
            <li x-text="error"></li>
        </template>
    </ul>
</div>
