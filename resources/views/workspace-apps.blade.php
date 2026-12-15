<x-app-layout compact-header>
    <section class="mx-auto max-w-[76rem]" aria-labelledby="workspace-apps-heading">
        <h1 id="workspace-apps-heading" class="text-4xl font-extrabold tracking-tight text-[#101b4e] sm:text-4xl lg:text-5xl">
            Aplikasi Workspace
        </h1>
        <p class="mt-2 text-base text-slate-600 sm:text-xl">Pilih aplikasi untuk mulai bekerja.</p>

        <article class="relative isolate mt-6 grid overflow-hidden rounded-[2rem] border-2 border-white bg-white shadow-xl shadow-blue-950/10 lg:mt-8 lg:min-h-[18rem] lg:grid-cols-[3fr_2fr]">
            <div class="z-10 flex flex-col items-start gap-5 p-6 sm:flex-row sm:gap-6 sm:p-8 lg:items-start lg:px-9 lg:py-10 xl:px-10">
                <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-teal-50 text-teal-600 lg:h-20 lg:w-20" aria-hidden="true">
                    @include('layouts.sidebar-icon', ['icon' => 'statistics', 'iconClass' => 'h-9 w-9 lg:h-10 lg:w-10'])
                </span>
                <div>
                    <h2 class="text-3xl font-extrabold tracking-tight text-[#101b4e] sm:text-3xl lg:text-4xl">Monev SBD</h2>
                    <p class="mt-2 text-base text-slate-600 lg:text-xl">Monitoring dan kompilasi SNP Dewas.</p>
                    <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3">
                        <a href="{{ $monevLoginUrl }}" target="_blank" rel="noopener noreferrer" aria-describedby="workspace-monev-new-tab"
                            class="inline-flex items-center gap-3 rounded-xl bg-blue-700 px-5 py-3 font-bold text-white shadow-sm transition hover:bg-blue-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-700 sm:px-5 sm:text-base">
                            Buka Monev SBD
                            <span aria-hidden="true" class="text-xl leading-none">↗</span>
                        </a>
                        <span id="workspace-monev-new-tab" class="text-sm text-slate-600 sm:text-base">Terbuka di tab baru</span>
                    </div>
                </div>
            </div>

            <div class="relative flex min-h-[12rem] items-center justify-center overflow-hidden bg-cyan-50 px-5 lg:min-h-0 lg:bg-transparent lg:px-0" aria-hidden="true">
                <div class="absolute inset-y-0 right-0 hidden w-full bg-gradient-to-br from-cyan-50 to-cyan-100 lg:block"
                    style="border-top-left-radius: 65% 100%"></div>
                <img src="{{ asset('images/workspace-monev.png') }}" alt="" fetchpriority="high"
                    class="relative z-10 h-auto max-h-52 w-full max-w-lg object-contain lg:max-h-[17rem]">
            </div>
        </article>
    </section>
</x-app-layout>
