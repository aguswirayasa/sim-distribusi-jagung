<?php

use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;

function vehicleForm(array $overrides = []): array
{
    return [
        'plate_number' => 'EA 1234 AB',
        'type' => 'Truk engkel',
        'capacity_kg' => '8000',
        'is_active' => '1',
        'notes' => '',
        ...$overrides,
    ];
}

describe('access', function () {
    it('redirects a guest to login', function (string $url) {
        $this->get($url)->assertRedirect(route('login'));
    })->with(['/admin/kendaraan', '/admin/kendaraan/tambah']);

    it('returns 403 to a buyer', function () {
        $vehicle = Vehicle::factory()->create();
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->get(route('admin.vehicles.index'))->assertForbidden();
        $this->actingAs($buyer)->get(route('admin.vehicles.create'))->assertForbidden();
        $this->actingAs($buyer)->get(route('admin.vehicles.edit', $vehicle))->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.vehicles.store'), vehicleForm())->assertForbidden();
        $this->actingAs($buyer)->delete(route('admin.vehicles.destroy', $vehicle))->assertForbidden();

        expect(Vehicle::count())->toBe(1);
    });

    it('shows every page to an admin', function () {
        $vehicle = Vehicle::factory()->create();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.vehicles.index'))->assertOk()->assertSee($vehicle->plate_number);
        $this->get(route('admin.vehicles.create'))->assertOk();
        $this->get(route('admin.vehicles.edit', $vehicle))->assertOk();
    });
});

describe('admin CRUD', function () {
    beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

    it('creates a vehicle with the plate upper-case and evenly spaced', function (string $typed, string $stored) {
        $this->post(route('admin.vehicles.store'), vehicleForm(['plate_number' => $typed]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.vehicles.index'));

        $vehicle = Vehicle::sole();
        expect($vehicle->plate_number)->toBe($stored)
            ->and($vehicle->capacity_kg)->toBe('8000.00')
            ->and($vehicle->is_active)->toBeTrue();
    })->with([
        ['ea 1234 ab', 'EA 1234 AB'],
        ['  ea1234ab ', 'EA 1234 AB'],
        ['b  77  xyz', 'B 77 XYZ'],
        ['dk 5', 'DK 5'],
    ]);

    it('BB-13 rejects a duplicate plate number, however it is typed', function (string $typed) {
        Vehicle::factory()->create(['plate_number' => 'EA 1234 AB']);

        $this->post(route('admin.vehicles.store'), vehicleForm(['plate_number' => $typed]))
            ->assertSessionHasErrors(['plate_number' => 'Plat nomor sudah dipakai kendaraan lain.']);

        expect(Vehicle::count())->toBe(1);
    })->with(['EA 1234 AB', 'ea 1234 ab', 'EA1234AB']);

    it('keeps its own plate when editing', function () {
        $vehicle = Vehicle::factory()->create(['plate_number' => 'EA 1234 AB']);

        $this->put(route('admin.vehicles.update', $vehicle), vehicleForm(['type' => 'Truk fuso', 'capacity_kg' => '12500.5']))
            ->assertSessionHasNoErrors();

        expect($vehicle->fresh()->only(['type', 'capacity_kg']))->toBe(['type' => 'Truk fuso', 'capacity_kg' => '12500.50']);
    });

    it('validates the form', function (array $input, array $errors) {
        $this->post(route('admin.vehicles.store'), vehicleForm($input))->assertSessionHasErrors($errors);

        expect(Vehicle::count())->toBe(0);
    })->with([
        'empty' => [['plate_number' => '', 'type' => '', 'capacity_kg' => ''], ['plate_number', 'type', 'capacity_kg']],
        'bad plate' => [['plate_number' => '1234 EA'], ['plate_number']],
        'zero capacity' => [['capacity_kg' => '0'], ['capacity_kg']],
        'negative capacity' => [['capacity_kg' => '-5'], ['capacity_kg']],
        'text capacity' => [['capacity_kg' => 'banyak'], ['capacity_kg']],
        'three decimals' => [['capacity_kg' => '10.555'], ['capacity_kg']],
    ]);

    it('toggles active from the form', function () {
        $vehicle = Vehicle::factory()->create(['plate_number' => 'EA 1234 AB']);

        $this->put(route('admin.vehicles.update', $vehicle), vehicleForm(['is_active' => '0']));
        expect($vehicle->fresh()->is_active)->toBeFalse();

        $this->put(route('admin.vehicles.update', $vehicle), vehicleForm(['is_active' => '1']));
        expect($vehicle->fresh()->is_active)->toBeTrue();
    });

    it('filters by status and searches', function () {
        Vehicle::factory()->create(['plate_number' => 'EA 1111 AA', 'type' => 'Truk engkel']);
        Vehicle::factory()->inactive()->create(['plate_number' => 'EA 2222 BB', 'type' => 'Pikap']);

        $this->get(route('admin.vehicles.index', ['status' => 'nonaktif']))->assertSee('EA 2222 BB')->assertDontSee('EA 1111 AA');
        $this->get(route('admin.vehicles.index', ['status' => 'aktif']))->assertSee('EA 1111 AA')->assertDontSee('EA 2222 BB');
        $this->get(route('admin.vehicles.index', ['q' => 'pikap']))->assertSee('EA 2222 BB')->assertDontSee('EA 1111 AA');
    });

    it('deletes a vehicle that was never on a shipment', function () {
        $vehicle = Vehicle::factory()->create();

        $this->get(route('admin.vehicles.edit', $vehicle))->assertSee('Hapus kendaraan?');
        $this->delete(route('admin.vehicles.destroy', $vehicle))->assertSessionHas('success');

        expect($vehicle->fresh())->toBeNull();
    });

    it('deactivates instead of deleting a vehicle that has shipments', function () {
        $vehicle = Vehicle::factory()->create();
        Shipment::factory()->selesai()->for($vehicle)->create();

        $this->get(route('admin.vehicles.edit', $vehicle))->assertSee('Nonaktifkan kendaraan?');
        $this->delete(route('admin.vehicles.destroy', $vehicle))
            ->assertRedirect(route('admin.vehicles.index'))
            ->assertSessionHas('info', fn (string $m) => str_contains($m, 'dinonaktifkan, bukan dihapus'));

        expect($vehicle->fresh())->not->toBeNull()->and($vehicle->fresh()->is_active)->toBeFalse();
    });

    it('marks a vehicle that is on an unfinished delivery', function () {
        Shipment::factory()->dalamPengiriman()->for(Vehicle::factory()->state(['plate_number' => 'EA 9999 ZZ']))->create();

        $this->get(route('admin.vehicles.index'))->assertSee('Sedang mengirim');
    });
});

it('T6.4 shows the capacity in the edit form without trailing zeros', function () {
    $vehicle = Vehicle::factory()->capacity('8000')->create();

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.vehicles.edit', $vehicle))
        ->assertOk()
        ->assertSee('value="8000"', false)
        ->assertDontSee('value="8000.00"', false);
});
