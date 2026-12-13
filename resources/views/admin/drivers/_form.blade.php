{{-- Shared create/edit fields. Expects $driver. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-input name="name" label="Nama pengemudi" :value="$driver->name" required autofocus autocomplete="off" />
    <x-input name="phone" label="Nomor telepon / WhatsApp" type="tel" inputmode="tel" :value="$driver->phone" required placeholder="08xxxxxxxxxx" />
    <x-input name="license_number" label="Nomor SIM" :value="$driver->license_number" autocomplete="off" help="Opsional." />

    <x-checkbox name="is_active" label="Aktif" help="Hanya pengemudi aktif yang bisa dijadwalkan." :checked="$driver->is_active" class="sm:pt-7" />

    <x-textarea name="notes" label="Catatan" :value="$driver->notes" rows="2" class="sm:col-span-2" />
</div>
