{{-- Shared create/edit fields. Expects $vehicle. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-input name="plate_number" label="Plat nomor" :value="$vehicle->plate_number" required autofocus autocomplete="off" placeholder="EA 1234 AB" help="Huruf besar dan spasi diatur otomatis." />
    <x-input name="type" label="Jenis kendaraan" :value="$vehicle->type" required placeholder="Truk engkel" list="vehicle-types" />
    <datalist id="vehicle-types">
        <option value="Truk engkel"></option>
        <option value="Truk tronton"></option>
        <option value="Truk fuso"></option>
        <option value="Pikap"></option>
    </datalist>
    <x-input name="capacity_kg" label="Kapasitas muat" type="number" step="0.01" min="0.01" inputmode="decimal" suffix="kg" :value="$vehicle->capacity_kg" required help="Pesanan yang lebih berat dari ini tidak bisa dijadwalkan dengan kendaraan ini." />

    <div class="sm:pt-7">
        <input type="hidden" name="is_active" value="0">
        <label class="flex min-h-[42px] cursor-pointer items-center gap-3">
            <input type="checkbox" name="is_active" value="1" class="size-5 rounded-sm border-line text-primary focus:ring-focus/30"
                @checked(filter_var(old('is_active', $vehicle->is_active), FILTER_VALIDATE_BOOL))>
            <span>
                <span class="block font-bold">Aktif</span>
                <span class="block text-[13px] text-ink-muted">Hanya kendaraan aktif yang bisa dijadwalkan.</span>
            </span>
        </label>
    </div>

    <x-textarea name="notes" label="Catatan" :value="$vehicle->notes" rows="2" class="sm:col-span-2" />
</div>
