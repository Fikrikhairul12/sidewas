@props(['title', 'description', 'showEyebrow' => true])

<header class="snp-workflow-heading">
    @if ($showEyebrow)<p>SNP Dewas</p>@endif
    <h1>{{ $title }}</h1>
    <div>{{ $description }}</div>
</header>
