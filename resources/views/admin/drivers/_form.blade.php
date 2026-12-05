{{-- Shared create/edit fields. Expects $driver. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-input name="name" label="Nama pengemudi" :value="$driver->name" required autofocus autocomplete="off" />
    <x-input name="phone" label="Nomor telepon / WhatsApp" type="tel" inputmode="tel" :value="$driver->phone" required placeholder="08xxxxxxxxxx" />
    <x-input name="license_number" label="Nomor SIM" :value="$driver->license_number" autocomplete="off" help="Opsional." />

    <div class="sm:pt-7">
        <input type="hidden" name="is_active" value="0">
        <label class="flex min-h-[42px] cursor-pointer items-center gap-3">
            <input type="checkbox" name="is_active" value="1" class="size-5 rounded-sm border-line text-primary focus:ring-focus/30"
                @checked(filter_var(old('is_active', $driver->is_active), FILTER_VALIDATE_BOOL))>
            <span>
                <span class="block font-bold">Aktif</span>
                <span class="block text-[13px] text-ink-muted">Hanya pengemudi aktif yang bisa dijadwalkan.</span>
            </span>
        </label>
    </div>

    <x-textarea name="notes" label="Catatan" :value="$driver->notes" rows="2" class="sm:col-span-2" />
</div>
