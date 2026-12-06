<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\AdminSeeder;

it('BB-01 sends an admin to the admin dashboard after login', function () {
    $admin = User::factory()->admin()->create();

    $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard', absolute: false));

    $this->assertAuthenticatedAs($admin);
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Dasbor');
});

it('sends a buyer to the buyer dashboard after login', function () {
    $buyer = User::factory()->create();

    $this->post('/login', ['email' => $buyer->email, 'password' => 'password'])
        ->assertRedirect(route('buyer.dashboard', absolute: false));

    $this->get(route('buyer.dashboard'))->assertOk();
});

it('BB-02 rejects a wrong password with an Indonesian message', function () {
    $admin = User::factory()->admin()->create();

    $this->from('/login')
        ->post('/login', ['email' => $admin->email, 'password' => 'salah-sandi'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

    $this->assertGuest();
});

it('BB-03 returns 403 when a buyer opens an admin page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('returns 403 when an admin opens a buyer page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('buyer.dashboard'))
        ->assertForbidden();
});

it('redirects guests to login from both dashboards', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(['admin.dashboard', 'buyer.dashboard']);

it('sends /dashboard to the role dashboard', function (Role $role, string $route) {
    $this->actingAs(User::factory()->state(['role' => $role])->create())
        ->get('/dashboard')
        ->assertRedirect(route($route, absolute: false));
})->with([
    [Role::Admin, 'admin.dashboard'],
    [Role::Pembeli, 'buyer.dashboard'],
]);

it('sends a signed-in user away from the login page to their dashboard', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/login')
        ->assertRedirect(route('admin.dashboard', absolute: false));
});

it('gives a registered user the pembeli role, even if the form asks for admin', function () {
    $this->post('/register', [
        'name' => 'Pembeli Contoh',
        'email' => 'pembeli@contoh.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'phone' => '081234567890',
        'regency' => 'Bangli',
        'address' => 'Jl. Contoh No. 1',
        'role' => 'admin',
    ])->assertRedirect(route('buyer.dashboard', absolute: false));

    expect(User::where('email', 'pembeli@contoh.test')->sole()->role)->toBe(Role::Pembeli);
});

/** Set an env var the way dotenv does, so env() sees it whatever .env holds. */
function setSeedEnv(string $key, ?string $value): void
{
    if ($value === null) {
        unset($_SERVER[$key], $_ENV[$key]);
        putenv($key);

        return;
    }

    $_SERVER[$key] = $_ENV[$key] = $value;
    putenv("{$key}={$value}");
}

describe('AdminSeeder', function () {
    beforeEach(function () {
        $this->originalSeedEnv = [
            'SEED_ADMIN_PASSWORD' => $_SERVER['SEED_ADMIN_PASSWORD'] ?? null,
            'SEED_ADMIN_EMAIL' => $_SERVER['SEED_ADMIN_EMAIL'] ?? null,
        ];
    });

    afterEach(function () {
        foreach ($this->originalSeedEnv as $key => $value) {
            setSeedEnv($key, $value);
        }
    });

    it('fails loudly when SEED_ADMIN_PASSWORD is empty', function () {
        setSeedEnv('SEED_ADMIN_PASSWORD', '');

        $this->seed(AdminSeeder::class);
    })->throws(RuntimeException::class, 'SEED_ADMIN_PASSWORD is empty');

    it('refuses a short password', function () {
        setSeedEnv('SEED_ADMIN_PASSWORD', 'short');

        $this->seed(AdminSeeder::class);
    })->throws(RuntimeException::class, 'at least 8');

    it('creates an admin who can log in, and is safe to re-run', function () {
        setSeedEnv('SEED_ADMIN_PASSWORD', 'rahasia-panjang');
        setSeedEnv('SEED_ADMIN_EMAIL', 'pemilik@udprasetya.test');

        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'pemilik@udprasetya.test')->sole();
        expect($admin->role)->toBe(Role::Admin);

        $this->post('/login', ['email' => $admin->email, 'password' => 'rahasia-panjang'])
            ->assertRedirect(route('admin.dashboard', absolute: false));
    });
});

describe('intended URL after login', function () {
    it('sends a buyer who first opened an admin page to the buyer dashboard', function () {
        $buyer = User::factory()->create();

        $this->get('/admin/dashboard')->assertRedirect(route('login'));

        $this->post('/login', ['email' => $buyer->email, 'password' => 'password'])
            ->assertRedirect(route('buyer.dashboard', absolute: false));

        expect(session()->has('url.intended'))->toBeFalse();
    });

    it('sends an admin whose intended URL is a buyer page to the admin dashboard', function () {
        $admin = User::factory()->admin()->create();

        $this->withSession(['url.intended' => url('/pembeli/pesanan/5')])
            ->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard', absolute: false));
    });

    it('still follows an intended admin page for an admin', function () {
        $admin = User::factory()->admin()->create();

        $this->withSession(['url.intended' => url('/admin/kendaraan')])
            ->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(url('/admin/kendaraan'));
    });

    it('still follows an intended buyer page for a buyer', function () {
        $buyer = User::factory()->create();

        $this->withSession(['url.intended' => url('/pembeli/pesanan')])
            ->post('/login', ['email' => $buyer->email, 'password' => 'password'])
            ->assertRedirect(url('/pembeli/pesanan'));
    });

    it('does not treat a path that only starts with the same letters as the other area', function () {
        $buyer = User::factory()->create();

        $this->withSession(['url.intended' => url('/administrasi')])
            ->post('/login', ['email' => $buyer->email, 'password' => 'password'])
            ->assertRedirect(url('/administrasi'));
    });
});
