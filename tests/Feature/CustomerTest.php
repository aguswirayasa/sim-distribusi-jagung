<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\Settings;

function buyerRegistration(array $overrides = []): array
{
    return [
        'name' => 'Komang Contoh',
        'email' => 'komang@contoh.test',
        'phone' => '0812 3456 7890',
        'business_name' => 'Peternakan Contoh',
        'regency' => 'Bangli',
        'address' => 'Jl. Contoh No. 1, Bangli',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$overrides,
    ];
}

function customerForm(array $overrides = []): array
{
    return [
        'name' => 'Wayan Contoh',
        'business_name' => 'Toko Contoh',
        'phone' => '081234567890',
        'regency' => 'Tabanan',
        'address' => 'Br. Contoh, Tabanan',
        'notes' => 'Pesan lewat WhatsApp',
        ...$overrides,
    ];
}

describe('access', function () {
    it('redirects a guest to login', function (string $url) {
        $this->get($url)->assertRedirect(route('login'));
    })->with([
        'index' => '/admin/pelanggan',
        'create' => '/admin/pelanggan/tambah',
    ]);

    it('returns 403 to a buyer, including on /admin/pelanggan', function () {
        $customer = Customer::factory()->create();
        $buyer = User::factory()->create();

        foreach ([
            route('admin.customers.index'),
            route('admin.customers.create'),
            route('admin.customers.show', $customer),
            route('admin.customers.edit', $customer),
        ] as $url) {
            $this->actingAs($buyer)->get($url)->assertForbidden();
        }

        $this->actingAs($buyer)->post(route('admin.customers.store'), customerForm())->assertForbidden();
        $this->actingAs($buyer)->delete(route('admin.customers.destroy', $customer))->assertForbidden();
        expect(Customer::count())->toBe(1);
    });

    it('shows every page to an admin', function () {
        $customer = Customer::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.customers.index'))->assertOk()->assertSee($customer->name);
        $this->actingAs($admin)->get(route('admin.customers.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.customers.show', $customer))->assertOk()->assertSee($customer->phone);
        $this->actingAs($admin)->get(route('admin.customers.edit', $customer))->assertOk();
    });

    it('shows the Pelanggan menu item to an admin', function () {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.dashboard'))
            ->assertSee(route('admin.customers.index'));
    });
});

describe('registration', function () {
    it('BB-04 creates a buyer account and its customer profile, and logs in', function () {
        $this->post('/register', buyerRegistration())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('buyer.dashboard', absolute: false));

        $user = User::where('email', 'komang@contoh.test')->sole();
        $this->assertAuthenticatedAs($user);

        expect($user->role)->toBe(Role::Pembeli)
            ->and($user->customer)->not->toBeNull()
            ->and($user->customer->only(['name', 'business_name', 'phone', 'regency', 'address']))->toBe([
                'name' => 'Komang Contoh',
                'business_name' => 'Peternakan Contoh',
                'phone' => '0812 3456 7890',
                'regency' => 'Bangli',
                'address' => 'Jl. Contoh No. 1, Bangli',
            ]);
    });

    it('BB-05 rejects an email that is already used', function () {
        User::factory()->create(['email' => 'komang@contoh.test']);

        $this->from('/register')->post('/register', buyerRegistration())
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => 'Email sudah terdaftar. Masuk, atau pakai email lain.']);

        $this->assertGuest();
        expect(User::count())->toBe(1)->and(Customer::count())->toBe(0);
    });

    it('requires the customer fields and a regency from Settings', function () {
        $this->post('/register', buyerRegistration(['phone' => '', 'regency' => 'Badung', 'address' => '']))
            ->assertSessionHasErrors(['phone', 'regency', 'address']);

        $this->post('/register', buyerRegistration(['phone' => 'telepon saya']))
            ->assertSessionHasErrors(['phone' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda hubung, dan + di depan.']);

        expect(User::count())->toBe(0)->and(Customer::count())->toBe(0);
    });

    it('creates nothing when the customer row cannot be written', function () {
        Customer::creating(fn () => throw new RuntimeException('disk full'));

        expect(fn () => $this->withoutExceptionHandling()->post('/register', buyerRegistration()))
            ->toThrow(RuntimeException::class);

        expect(User::count())->toBe(0);
    });

    it('lists the regencies from Settings on the register page', function () {
        Settings::set('regencies', ['Bangli', 'Gianyar']);

        $this->get('/register')->assertOk()->assertSee('Gianyar')->assertDontSee('Tabanan');
    });
});

describe('buyer profile', function () {
    it('shows and updates the customer fields with the account', function () {
        $customer = Customer::factory()->withUser()->create(['regency' => 'Bangli']);
        $user = $customer->user;

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee($customer->phone)->assertSee('Kabupaten');

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Nama Baru',
            'email' => $user->email,
            'phone' => '080011112222',
            'business_name' => '',
            'regency' => 'Karangasem',
            'address' => 'Alamat baru',
        ])->assertSessionHasNoErrors()->assertRedirect('/profile');

        expect($customer->fresh()->only(['name', 'phone', 'business_name', 'regency', 'address']))->toBe([
            'name' => 'Nama Baru',
            'phone' => '080011112222',
            'business_name' => null,
            'regency' => 'Karangasem',
            'address' => 'Alamat baru',
        ])->and($user->fresh()->name)->toBe('Nama Baru');
    });

    it('creates the customer row for a buyer who has none yet', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Lengkapi data usaha');

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '080011112222',
            'regency' => 'Tabanan',
            'address' => 'Alamat',
        ])->assertSessionHasNoErrors();

        expect($user->fresh()->customer?->regency)->toBe('Tabanan');
    });

    it('requires the customer fields for a buyer but not for an admin', function () {
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->patch('/profile', ['name' => 'X', 'email' => $buyer->email])
            ->assertSessionHasErrors(['phone', 'regency', 'address']);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patch('/profile', ['name' => 'Pemilik', 'email' => $admin->email])
            ->assertSessionHasNoErrors();

        expect(Customer::count())->toBe(0);
    });

    it('keeps a regency that was removed from Settings valid for its customer', function () {
        $customer = Customer::factory()->withUser()->create(['regency' => 'Bangli']);
        Settings::set('regencies', ['Tabanan']);

        $this->actingAs($customer->user)->patch('/profile', [
            'name' => $customer->name, 'email' => $customer->user->email,
            'phone' => $customer->phone, 'regency' => 'Bangli', 'address' => $customer->address,
        ])->assertSessionHasNoErrors();
    });
});

describe('buyer account deletion', function () {
    it('deletes the customer row with the account when the buyer has no orders', function () {
        $customer = Customer::factory()->withUser()->create();
        $user = $customer->user;

        $this->actingAs($user)->get('/profile')->assertSee('Hapus akun');

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        expect($user->fresh())->toBeNull()->and($customer->fresh())->toBeNull();
    });

    it('refuses with an Indonesian message when the buyer has orders', function () {
        $customer = Customer::factory()->withUser()->create();
        Order::factory()->for($customer)->create();
        $user = $customer->user;

        $this->actingAs($user)->get('/profile')
            ->assertSee('Akun tidak dapat dihapus karena Anda sudah memiliki pesanan')
            ->assertDontSee('Ya, hapus akun');

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'Akun tidak dapat dihapus'));

        $this->assertAuthenticatedAs($user);
        expect($user->fresh())->not->toBeNull()->and($customer->fresh())->not->toBeNull();
    });
});

describe('admin CRUD', function () {
    beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

    it('creates a customer without a login account', function () {
        $this->post(route('admin.customers.store'), customerForm())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $customer = Customer::sole();
        expect($customer->user_id)->toBeNull()
            ->and($customer->name)->toBe('Wayan Contoh')
            ->and($customer->notes)->toBe('Pesan lewat WhatsApp');
    });

    it('validates the form', function () {
        $this->post(route('admin.customers.store'), customerForm(['name' => '', 'phone' => 'abc', 'regency' => 'Jakarta', 'address' => '']))
            ->assertSessionHasErrors(['name', 'phone', 'regency', 'address']);

        expect(Customer::count())->toBe(0);
    });

    it('cannot link a customer to a user through the form', function () {
        $user = User::factory()->create();

        $this->post(route('admin.customers.store'), customerForm(['user_id' => $user->id]))->assertSessionHasNoErrors();

        expect(Customer::sole()->user_id)->toBeNull();
    });

    it('updates a customer', function () {
        $customer = Customer::factory()->create();

        $this->put(route('admin.customers.update', $customer), customerForm(['name' => 'Nama Diubah']))
            ->assertRedirect(route('admin.customers.show', $customer));

        expect($customer->fresh()->name)->toBe('Nama Diubah');
    });

    it('keeps an admin rename of a registered customer after the buyer saves their profile', function () {
        $customer = Customer::factory()->withUser()->create(['name' => 'Nama Lama', 'regency' => 'Bangli']);
        $user = $customer->user;

        $this->get(route('admin.customers.edit', $customer))
            ->assertSee('Pembeli juga dapat mengubah data ini dari halaman profilnya.');

        $this->put(route('admin.customers.update', $customer), customerForm(['name' => 'Diubah Admin', 'regency' => 'Bangli']))
            ->assertSessionHasNoErrors();

        expect($customer->fresh()->name)->toBe('Diubah Admin')
            ->and($user->fresh()->name)->toBe('Diubah Admin');

        // The buyer saves the profile without touching the name (the form posts the current account name).
        $user->refresh();
        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '080099998888',
            'regency' => 'Bangli',
            'address' => 'Alamat baru',
        ])->assertSessionHasNoErrors();

        expect($customer->fresh()->name)->toBe('Diubah Admin')
            ->and($user->fresh()->name)->toBe('Diubah Admin')
            ->and($customer->fresh()->phone)->toBe('080099998888');
    });

    it('does not touch any account when renaming an admin-created customer', function () {
        $customer = Customer::factory()->create();
        $users = User::count();

        $this->put(route('admin.customers.update', $customer), customerForm(['name' => 'Nama Baru']))->assertSessionHasNoErrors();

        expect($customer->fresh()->user_id)->toBeNull()->and(User::count())->toBe($users);
    });

    it('searches by name, business, phone or regency, and pages the list', function () {
        Customer::factory()->create(['name' => 'Ayu Cari', 'business_name' => null]);
        Customer::factory()->create(['name' => 'Budi Lain', 'business_name' => 'Kandang Mulia']);
        Customer::factory()->count(20)->create();

        $this->get(route('admin.customers.index', ['q' => 'ayu cari']))->assertSee('Ayu Cari')->assertDontSee('Budi Lain');
        $this->get(route('admin.customers.index', ['q' => 'Mulia']))->assertSee('Budi Lain')->assertDontSee('Ayu Cari');
        $this->get(route('admin.customers.index', ['q' => 'tidak-ada-xyz']))->assertSee('Tidak ada pelanggan yang cocok');
        $this->get(route('admin.customers.index'))->assertSee('dari 22')->assertSee('page=2', false);
    });

    it('shows the customer orders on the detail page', function () {
        $customer = Customer::factory()->create();
        $order = Order::factory()->for($customer)->create();

        $this->get(route('admin.customers.show', $customer))
            ->assertSee($order->code)
            ->assertSee('Sisa tagihan')
            ->assertDontSee('Ya, hapus');
    });

    it('deletes a customer that has no orders', function () {
        $customer = Customer::factory()->create();

        $this->get(route('admin.customers.show', $customer))->assertSee('Ya, hapus');

        $this->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.index'))
            ->assertSessionHas('success');

        expect($customer->fresh())->toBeNull();
    });

    it('deletes the login of a registered customer that has no orders, in the same step', function () {
        $customer = Customer::factory()->withUser()->create();
        $user = $customer->user;

        $this->delete(route('admin.customers.destroy', $customer))->assertSessionHas('success');

        expect($customer->fresh())->toBeNull()->and($user->fresh())->toBeNull();
    });

    it('refuses to delete a customer that has orders', function () {
        $customer = Customer::factory()->withUser()->create();
        Order::factory()->for($customer)->create();

        $this->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.show', $customer))
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'sudah memiliki pesanan'));

        expect($customer->fresh())->not->toBeNull()->and($customer->user->fresh())->not->toBeNull();
    });
});
