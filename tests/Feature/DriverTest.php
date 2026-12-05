<?php

use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;

function driverForm(array $overrides = []): array
{
    return [
        'name' => 'Ketut Contoh',
        'phone' => '081234567890',
        'license_number' => 'b2 umum 1234',
        'is_active' => '1',
        'notes' => '',
        ...$overrides,
    ];
}

describe('access', function () {
    it('redirects a guest to login', function (string $url) {
        $this->get($url)->assertRedirect(route('login'));
    })->with(['/admin/pengemudi', '/admin/pengemudi/tambah']);

    it('returns 403 to a buyer', function () {
        $driver = Driver::factory()->create();
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->get(route('admin.drivers.index'))->assertForbidden();
        $this->actingAs($buyer)->get(route('admin.drivers.create'))->assertForbidden();
        $this->actingAs($buyer)->get(route('admin.drivers.edit', $driver))->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.drivers.store'), driverForm())->assertForbidden();
        $this->actingAs($buyer)->delete(route('admin.drivers.destroy', $driver))->assertForbidden();

        expect(Driver::count())->toBe(1);
    });

    it('shows every page to an admin', function () {
        $driver = Driver::factory()->create();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.drivers.index'))->assertOk()->assertSee($driver->name);
        $this->get(route('admin.drivers.create'))->assertOk();
        $this->get(route('admin.drivers.edit', $driver))->assertOk();
    });
});

describe('admin CRUD', function () {
    beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

    it('creates a driver', function () {
        $this->post(route('admin.drivers.store'), driverForm())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.drivers.index'))
            ->assertSessionHas('success');

        expect(Driver::sole()->only(['name', 'phone', 'license_number', 'is_active']))->toBe([
            'name' => 'Ketut Contoh',
            'phone' => '081234567890',
            'license_number' => 'B2 UMUM 1234',
            'is_active' => true,
        ]);
    });

    it('allows an empty licence number', function () {
        $this->post(route('admin.drivers.store'), driverForm(['license_number' => '  ']))->assertSessionHasNoErrors();

        expect(Driver::sole()->license_number)->toBeNull();
    });

    it('validates the form', function (array $input, array $errors) {
        $this->post(route('admin.drivers.store'), driverForm($input))->assertSessionHasErrors($errors);

        expect(Driver::count())->toBe(0);
    })->with([
        'empty' => [['name' => '', 'phone' => ''], ['name', 'phone']],
        'phone with letters' => [['phone' => 'nomor saya'], ['phone']],
        'phone too short' => [['phone' => '0812'], ['phone']],
        'licence with symbols' => [['license_number' => 'SIM#@!'], ['license_number']],
        'licence too long' => [['license_number' => str_repeat('1', 51)], ['license_number']],
    ]);

    it('updates a driver and toggles active', function () {
        $driver = Driver::factory()->create();

        $this->put(route('admin.drivers.update', $driver), driverForm(['name' => 'Nama Baru', 'is_active' => '0']))
            ->assertSessionHasNoErrors();

        expect($driver->fresh()->name)->toBe('Nama Baru')->and($driver->fresh()->is_active)->toBeFalse();
    });

    it('filters by status and searches', function () {
        Driver::factory()->create(['name' => 'Aktif Satu']);
        Driver::factory()->inactive()->create(['name' => 'Nonaktif Dua']);

        $this->get(route('admin.drivers.index', ['status' => 'nonaktif']))->assertSee('Nonaktif Dua')->assertDontSee('Aktif Satu');
        $this->get(route('admin.drivers.index', ['q' => 'satu']))->assertSee('Aktif Satu')->assertDontSee('Nonaktif Dua');
    });

    it('deletes a driver who was never on a shipment', function () {
        $driver = Driver::factory()->create();

        $this->delete(route('admin.drivers.destroy', $driver))->assertSessionHas('success');

        expect($driver->fresh())->toBeNull();
    });

    it('deactivates instead of deleting a driver who has shipments', function () {
        $driver = Driver::factory()->create();
        Shipment::factory()->selesai()->for($driver)->create();

        $this->get(route('admin.drivers.edit', $driver))->assertSee('Nonaktifkan pengemudi?');
        $this->delete(route('admin.drivers.destroy', $driver))
            ->assertSessionHas('info', fn (string $m) => str_contains($m, 'dinonaktifkan, bukan dihapus'));

        expect($driver->fresh())->not->toBeNull()->and($driver->fresh()->is_active)->toBeFalse();
    });
});
