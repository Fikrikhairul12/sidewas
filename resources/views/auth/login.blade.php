<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0b344b">

        <title>Masuk | SIDEWAS</title>
        <link rel="icon" href="{{ asset('storage/images/icon-sidewas.png') }}">

        @vite(['resources/css/login.css', 'resources/js/login.js'])
    </head>
    <body class="sidewas-login">
        <x-navigation-loading />

        <main class="sidewas-login__shell">
            <div class="sidewas-login__brand">
                <div class="sidewas-login__brand-content">
                    <div class="sidewas-login__logo">
                        <img src="{{ Vite::asset('resources/js/kunjungan/logo-sidewas.png') }}"
                            alt="SIDEWAS" width="612" height="242">
                    </div>

                    <p class="sidewas-login__system">
                        <span>Sistem Informasi</span>
                        <span>Dewan Pengawas</span>
                    </p>
                    <p class="sidewas-login__institution">Sekretariat Dewan Pengawas BPJS Ketenagakerjaan</p>
                </div>

                <div class="sidewas-login__art" aria-hidden="true">
                    <div class="sidewas-login__bars">
                        @foreach ([31, 48, 40, 64, 51, 83, 69] as $height)
                            <span style="--bar-height: {{ $height }}%"></span>
                        @endforeach
                    </div>
                    <div class="sidewas-login__trend"></div>
                </div>
            </div>

            <section class="sidewas-login__panel" aria-labelledby="login-title">
                <div class="sidewas-login__content">
                    <header class="sidewas-login__header">
                        <h1 id="login-title">Selamat Datang</h1>
                        <p>Masuk ke akun SIDEWAS Anda.</p>
                    </header>

                    <x-auth-session-status class="sidewas-login__notice" role="status"
                        :status="session('status') === __('passwords.reset') ? 'Kata sandi berhasil diatur ulang.' : session('status')" />

                    @if (session('error'))
                        <p class="sidewas-login__notice sidewas-login__notice--error" role="alert">
                            {{ session('error') }}
                        </p>
                    @endif

                    <form method="POST" action="{{ route('login') }}" class="sidewas-login__form" data-login-form
                        aria-describedby="login-password-help">
                        @csrf

                        <div class="sidewas-login__field">
                            <label for="email">Email</label>
                            <input id="email" class="sidewas-login__input" type="email" name="email"
                                value="{{ old('email') }}" autocomplete="username" required
                                @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                            <x-input-error id="login-email-error" :messages="$errors->get('email')"
                                class="sidewas-login__error" role="alert" />
                        </div>

                        <div class="sidewas-login__field">
                            <label for="password">Kata sandi</label>
                            <div class="sidewas-login__password">
                                <input id="password" class="sidewas-login__input" type="password" name="password"
                                    autocomplete="current-password" required
                                    @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                                <button class="sidewas-login__toggle" type="button" aria-label="Tampilkan kata sandi"
                                    aria-controls="password" aria-pressed="false" data-login-password-toggle hidden>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M2 12s3.8-6 10-6 10 6 10 6-3.8 6-10 6-10-6-10-6Z" />
                                        <circle cx="12" cy="12" r="2.6" />
                                        <path class="sidewas-login__eye-slash" d="m4 4 16 16" />
                                    </svg>
                                </button>
                            </div>
                            <x-input-error id="login-password-error" :messages="$errors->get('password')"
                                class="sidewas-login__error" role="alert" />
                        </div>

                        <div class="sidewas-login__options">
                            <label for="remember_me" class="sidewas-login__remember">
                                <input id="remember_me" type="checkbox" name="remember" @checked(old('remember'))>
                                Ingat saya
                            </label>

                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
                            @endif
                        </div>

                        <button class="sidewas-login__button sidewas-login__button--primary" type="submit" data-login-submit>
                            <span class="sidewas-login__spinner" data-login-spinner hidden aria-hidden="true"></span>
                            <span data-login-submit-label>Masuk</span>
                        </button>
                        <p class="sidewas-login__help" id="login-password-help">Masuk dengan kata sandi khusus Super Admin.</p>
                    </form>

                    <div class="sidewas-login__divider" aria-hidden="true">atau</div>

                    <a class="sidewas-login__button sidewas-login__button--google" href="{{ route('google.redirect') }}"
                        aria-describedby="login-google-help">
                        <svg viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                            <path fill="#EA4335"
                                d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z" />
                            <path fill="#4285F4"
                                d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z" />
                            <path fill="#FBBC05"
                                d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24s.92 7.54 2.56 10.78l7.97-6.19z" />
                            <path fill="#34A853"
                                d="M24 48c6.48 0 11.93-2.13 15.89-5.8l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z" />
                        </svg>
                        Masuk dengan Google
                    </a>
                    <p class="sidewas-login__help sidewas-login__help--google" id="login-google-help">Gunakan akun Google @bpjsketenagakerjaan.go.id.</p>
                </div>
            </section>
        </main>
    </body>
</html>
