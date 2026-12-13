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
    <x-input name="capacity_kg" label="Kapasitas muat" type="number" step="0.01" min="0.01" inputmode="decimal" suffix="kg" :value="$vehicle->capacity_kg === null ? null : (string) (float) $vehicle->capacity_kg" required help="Pesanan yang lebih berat dari ini tidak bisa dijadwalkan dengan kendaraan ini." />

    <x-checkbox name="is_active" label="Aktif" help="Hanya kendaraan aktif yang bisa dijadwalkan." :checked="$vehicle->is_active" class="sm:pt-7" />

    <x-textarea name="notes" label="Catatan" :value="$vehicle->notes" rows="2" class="sm:col-span-2" />
</div>
