<?php

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;

it('T6.1 renders a labelled checkbox with a hidden unchecked value and help text', function () {
    $html = (string) $this->blade('<x-checkbox name="is_active" label="Aktif" help="Bantuan." :checked="true" class="sm:pt-7" />');

    expect($html)
        ->toContain('<div class="sm:pt-7">')
        ->toContain('<input type="hidden" name="is_active" value="0">')
        ->toContain('for="is_active"')
        ->toMatch('/<input\s+id="is_active"\s+name="is_active"\s+type="checkbox"\s+value="1"\s+checked/')
        ->toContain('aria-describedby="is_active-help"')
        ->toContain('<p id="is_active-help" class="mt-1 pl-8 text-[13px] text-ink-muted">Bantuan.</p>');
});

it('takes old() over :checked and can leave out the hidden input', function () {
    request()->setLaravelSession($session = app('session.store'));

    $session->put('_old_input', ['is_active' => '0']);
    $off = (string) $this->blade('<x-checkbox name="is_active" label="Aktif" :checked="true" />');

    $session->put('_old_input', ['remember' => 'on']);
    $on = (string) $this->blade('<x-checkbox name="remember" label="Ingat saya" :unchecked="false" />');

    expect($off)->not->toMatch('/type="checkbox"[^>]*checked/')
        ->and($on)->toMatch('/type="checkbox"[^>]*checked/')
        ->and($on)->not->toContain('type="hidden"');
});

it('shows the error under the box and marks it invalid', function () {
    $html = (string) $this->withViewErrors(['is_active' => 'Status wajib diisi.'])
        ->blade('<x-checkbox name="is_active" label="Aktif" help="Bantuan." />');

    expect($html)->toContain('aria-invalid="true"')
        ->toContain('aria-describedby="is_active-error"')
        ->toContain('Status wajib diisi.')
        ->not->toContain('Bantuan.');
});

it('is what the vehicle and driver forms use for Aktif, and unticking saves inactive', function (string $model, string $edit, string $update) {
    $admin = User::factory()->admin()->create();
    $record = $model::factory()->create(['is_active' => true]);

    $this->actingAs($admin)->get(route($edit, $record))
        ->assertOk()
        ->assertSee('<input type="hidden" name="is_active" value="0">', false)
        ->assertSee('Hanya ', false);

    $fields = $record instanceof Vehicle
        ? ['plate_number' => $record->plate_number, 'type' => $record->type, 'capacity_kg' => $record->capacity_kg]
        : ['name' => $record->name, 'phone' => '081234567890'];

    $this->actingAs($admin)->put(route($update, $record), [...$fields, 'is_active' => '0'])
        ->assertSessionHasNoErrors();

    expect($record->refresh()->is_active)->toBeFalse();
})->with([
    'vehicle' => [Vehicle::class, 'admin.vehicles.edit', 'admin.vehicles.update'],
    'driver' => [Driver::class, 'admin.drivers.edit', 'admin.drivers.update'],
]);
