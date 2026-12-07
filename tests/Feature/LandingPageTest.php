<?php

use App\Models\Customer;
use App\Models\User;
use App\Support\Settings;

it('T6.2 shows guests the business, the four ordering steps and the Masuk / Daftar buttons', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('UD Prasetya')
        ->assertSee('Jagung pipilan kering')
        ->assertSee('Kabupaten Bangli, Karangasem, dan Tabanan')
        ->assertSeeInOrder(['Cara memesan', 'Daftar dan kirim pesanan', 'Terima penawaran harga', 'Setujui atau tolak', 'Pantau pengiriman'])
        ->assertSee(route('login'), false)
        ->assertSee(route('register'), false);
});

it('shows no price and only one primary button', function () {
    $html = $this->get('/')->assertOk()->getContent();

    // rupiah() always prints "Rp " with a space; a CSRF token can contain "Rp" (PR #6).
    expect($html)->not->toContain('Rp ')
        ->and(substr_count($html, 'btn-primary'))->toBe(1);
});

it('follows the regencies and the business profile in Settings', function () {
    Settings::set('regencies', ['Bangli', 'Gianyar']);
    Settings::set('business_profile', [...Settings::businessProfile(), 'phone' => '0370 000000']);

    $this->get('/')
        ->assertOk()
        ->assertSee('Kab. Bangli dan Gianyar')
        ->assertSee('Telp. 0370 000000');
});

it('sends a signed-in user to their own dashboard', function (callable $user, string $route) {
    $this->actingAs($user())->get('/')->assertRedirect(route($route, absolute: false));
})->with([
    'admin' => [fn () => User::factory()->admin()->create(), 'admin.dashboard'],
    'buyer' => [fn () => Customer::factory()->withUser()->create()->user, 'buyer.dashboard'],
]);

it('T6.4 ends logout and account deletion with a flash on the landing page', function () {
    $buyer = Customer::factory()->withUser()->create()->user;

    $this->actingAs($buyer)->post(route('logout'))->assertRedirect('/');
    $this->get('/')->assertSee('Anda sudah keluar.');

    $other = User::factory()->create();
    $this->actingAs($other)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
    $this->get('/')->assertSee('Akun Anda sudah dihapus.');
});
