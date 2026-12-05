<x-guest-layout title="Daftar">
    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight">Daftar sebagai pembeli</h1>
        <p class="mt-1 text-ink-muted">Isi data akun dan alamat pengiriman Anda.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf

        <x-input name="name" label="Nama lengkap" required autofocus autocomplete="name" />
        <x-input name="email" label="Email" type="email" required autocomplete="username" />
        <x-input name="phone" label="Nomor telepon / WhatsApp" type="tel" inputmode="tel" required autocomplete="tel" placeholder="08xxxxxxxxxx" />
        <x-input name="business_name" label="Nama usaha" autocomplete="organization" help="Opsional, misalnya nama peternakan atau toko." />
        <x-select name="regency" label="Kabupaten" :options="array_combine($regencies, $regencies)" placeholder="Pilih kabupaten" required />
        <x-textarea name="address" label="Alamat lengkap" rows="3" required autocomplete="street-address" help="Alamat ini dipakai sebagai tujuan pengiriman bawaan." />
        <x-input name="password" label="Kata sandi" type="password" required autocomplete="new-password" />
        <x-input name="password_confirmation" label="Ulangi kata sandi" type="password" required autocomplete="new-password" />

        <div class="flex flex-wrap items-center justify-between gap-4 pt-1">
            <a class="text-[13px] text-primary underline-offset-2 hover:underline" href="{{ route('login') }}">Sudah punya akun? Masuk</a>
            <x-button variant="primary">Daftar</x-button>
        </div>
    </form>
</x-guest-layout>
