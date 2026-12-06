{{-- Shared create/edit fields. Expects $customer and $regencies. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-input name="name" label="Nama pelanggan" :value="$customer->name" required autofocus autocomplete="off" />
    <x-input name="business_name" label="Nama usaha" :value="$customer->business_name" help="Opsional, misalnya nama peternakan atau toko." />
    <x-input name="phone" label="Nomor telepon / WhatsApp" type="tel" inputmode="tel" :value="$customer->phone" required placeholder="08xxxxxxxxxx" />
    <x-select name="regency" label="Kabupaten" :options="array_combine($regencies, $regencies)" :value="$customer->regency" placeholder="Pilih kabupaten" required />
    <x-textarea name="address" label="Alamat lengkap" :value="$customer->address" rows="3" required class="sm:col-span-2" />
    <x-textarea name="notes" label="Catatan" :value="$customer->notes" rows="2" help="Hanya terlihat oleh admin." class="sm:col-span-2" />
</div>
