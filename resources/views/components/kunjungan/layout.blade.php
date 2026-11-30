@props(['title', 'page', 'payload'])

@php
    $workspace = app(\App\View\KunjunganWorkspaceData::class)->shell(auth()->user());
    $bootstrap = [
        'page' => $page,
        'workspace' => $workspace,
        'data' => $payload,
        'success' => session('success'),
        'errors' => $errors->getMessages(),
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ $workspace['locale'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | SIDEWAS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/css/kunjungan.css', 'resources/js/kunjungan.js'])
</head>

<body class="kunjungan-workspace antialiased">
    <div id="kunjungan-app"></div>
    <script type="application/json" id="kunjungan-data">{!! \Illuminate\Support\Js::encode($bootstrap) !!}</script>

    <dialog id="workspace-dialog" class="workspace-drawer" aria-labelledby="workspace-drawer-title">
        @include('layouts.sidebar', ['overlayNavigation' => true])
    </dialog>

    <noscript>
        <main class="workspace-container workspace-content">Aktifkan JavaScript untuk membuka Kunjungan Kerja.</main>
    </noscript>
</body>
</html>
