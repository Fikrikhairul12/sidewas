<x-app-layout>
    <section class="mx-auto max-w-6xl" aria-labelledby="workspace-apps-heading">
        <h1 id="workspace-apps-heading" class="text-3xl font-bold tracking-tight text-slate-900">Aplikasi Workspace</h1>

        <a href="{{ $monevLoginUrl }}" target="_blank" rel="noopener noreferrer"
            class="mt-6 flex max-w-xl items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-teal-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-teal-700">
            <span class="rounded-xl bg-teal-50 p-3 text-teal-800" aria-hidden="true">
                @include('layouts.sidebar-icon', ['icon' => 'statistics'])
            </span>
            <span>
                <span class="block text-lg font-bold text-slate-900">Monev SBD</span>
                <span class="mt-1 block text-sm text-slate-600">Monitoring dan kompilasi SNP Dewas.</span>
                <span class="mt-3 block text-sm font-semibold text-teal-800">Buka Monev SBD di tab baru <span aria-hidden="true">↗</span></span>
            </span>
        </a>
    </section>
</x-app-layout>
