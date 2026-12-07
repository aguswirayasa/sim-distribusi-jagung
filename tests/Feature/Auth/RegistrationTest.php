<?php

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'phone' => '081234567890',
        'regency' => 'Bangli',
        'address' => 'Jl. Contoh No. 1',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('buyer.dashboard', absolute: false))
        ->assertSessionHas('success', 'Akun pembeli Anda sudah dibuat. Buat pesanan pertama dari tombol Buat pesanan.');
});
