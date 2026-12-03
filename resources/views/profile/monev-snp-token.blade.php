<x-app-layout>
    <section class="mx-auto max-w-2xl rounded-lg bg-white p-6 shadow-sm">
        <h1 class="text-xl font-semibold">Token Monev SNP</h1>
        <p class="mt-2 text-sm">Salin token ini ke pengaturan akun Anda di Monev. Token hanya ditampilkan saat dibuat.</p>
        <input class="mt-4 w-full rounded border-slate-300 font-mono" aria-label="Token Monev SNP"
            type="text" value="{{ $token }}" readonly autocomplete="off" spellcheck="false">
        <p class="mt-2 text-sm">Berlaku sampai {{ $expiresAt->format('d/m/Y H:i') }}.</p>
        <a class="mt-4 inline-block underline" href="{{ route('profile.edit') }}">Kembali ke profil</a>
    </section>
</x-app-layout>
