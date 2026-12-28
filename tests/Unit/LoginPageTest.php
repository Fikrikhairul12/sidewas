<?php

use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
});

test('the login page renders its existing authentication options', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Sistem Informasi')
        ->assertSee('Dewan Pengawas')
        ->assertSee('<h1 id="login-title">Masuk</h1>', false)
        ->assertSeeInOrder(['sidewas-login__brand', 'sidewas-login__panel', 'Masuk dengan Google', 'data-login-form'], false)
        ->assertSee('action="'.route('login').'"', false)
        ->assertSee('name="_token"', false)
        ->assertSee('name="email"', false)
        ->assertSee('name="password"', false)
        ->assertSee('name="remember"', false)
        ->assertSee('data-login-password-toggle', false)
        ->assertSee('href="'.route('password.request').'"', false)
        ->assertSee('href="'.route('google.redirect').'"', false)
        ->assertSee('Masuk dengan Google')
        ->assertSee('data-navigation-indicator', false);
});

test('the login page displays validation errors and restores the email', function (): void {
    $this->from(route('login'))->post(route('login'), [
        'email' => 'alamat tidak valid',
        'password' => '',
    ])->assertRedirect(route('login'))->assertSessionHasErrors([
        'email' => 'Masukkan alamat email yang valid.',
        'password' => 'Masukkan kata sandi Anda.',
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('value="alamat tidak valid"', false)
        ->assertSee('aria-describedby="login-email-error"', false)
        ->assertSee('Masukkan kata sandi Anda.');
});

test('the password login keeps the institutional domain restriction', function (): void {
    $this->from(route('login'))->post(route('login'), [
        'email' => 'pengguna@example.com',
        'password' => 'contoh-kata-sandi',
    ])->assertRedirect(route('login'))->assertSessionHasErrors(['email']);

    $this->assertGuest();
});

test('the login page shows the error from a cancelled Google sign-in', function (): void {
    $this->get(route('google.callback', ['error' => 'access_denied']))
        ->assertRedirect(route('login'));

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Login dengan Google dibatalkan.');
});
