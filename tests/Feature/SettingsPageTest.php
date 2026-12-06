<?php

use App\Models\Customer;
use App\Models\User;
use App\Support\Settings;

function settingsForm(array $overrides = []): array
{
    return array_replace_recursive([
        'business_profile' => [
            'name' => 'UD Contoh Jagung',
            'owner' => 'Pemilik Contoh',
            'address' => 'Jl. Contoh No. 1',
            'phone' => '0800 1111 2222',
            'email' => 'usaha@contoh.test',
        ],
        'bank_accounts' => [
            ['bank' => 'Bank Contoh', 'account_number' => '0000-1111-22', 'account_name' => 'UD Contoh'],
            ['bank' => 'Bank Lain', 'account_number' => '333 444', 'account_name' => 'Pemilik Contoh'],
        ],
        'regencies' => ['Bangli', 'Gianyar', 'Tabanan'],
        'low_stock_kg' => '7500.5',
        'offer_valid_days' => '3',
    ], $overrides);
}

describe('access', function () {
    it('redirects a guest to login', function () {
        $this->get('/admin/pengaturan')->assertRedirect(route('login'));
        $this->put('/admin/pengaturan', settingsForm())->assertRedirect(route('login'));
    });

    it('returns 403 to a buyer', function () {
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->get(route('admin.settings.index'))->assertForbidden();
        $this->actingAs($buyer)->put(route('admin.settings.update'), settingsForm())->assertForbidden();

        expect(Settings::regencies())->toBe(['Bangli', 'Karangasem', 'Tabanan']);
    });

    it('shows the page with the defaults to an admin', function () {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('UD Prasetya')
            ->assertSee('Karangasem')
            ->assertSee('Belum ada rekening');
    });
});

describe('saving', function () {
    beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

    it('saves every value and shows it again after a reload', function () {
        $this->put(route('admin.settings.update'), settingsForm())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success', 'Pengaturan disimpan.');

        app()->forgetInstance(Settings::class);

        // toEqual, not toBe: MySQL JSON columns store object keys in their own
        // order, and nothing in the app reads these rows by key position.
        expect(Settings::businessProfile())->toEqual([
            'name' => 'UD Contoh Jagung',
            'owner' => 'Pemilik Contoh',
            'address' => 'Jl. Contoh No. 1',
            'phone' => '0800 1111 2222',
            'email' => 'usaha@contoh.test',
        ])
            ->and(Settings::bankAccounts())->toEqual([
                ['bank' => 'Bank Contoh', 'account_number' => '0000-1111-22', 'account_name' => 'UD Contoh'],
                ['bank' => 'Bank Lain', 'account_number' => '333 444', 'account_name' => 'Pemilik Contoh'],
            ])
            ->and(Settings::regencies())->toBe(['Bangli', 'Gianyar', 'Tabanan'])
            ->and(Settings::lowStockKg())->toBe('7500.50')
            ->and(Settings::offerValidDays())->toBe(3);

        $this->get(route('admin.settings.index'))
            ->assertSee('UD Contoh Jagung')
            ->assertSee('0000-1111-22')
            ->assertSee('Gianyar')
            ->assertSee('value="7500.50"', false)
            ->assertSee('value="3"', false);
    });

    it('drops blank rows and allows no bank account at all', function () {
        $form = settingsForm();
        $form['bank_accounts'] = [['bank' => '', 'account_number' => '', 'account_name' => '']];
        $form['regencies'] = ['Bangli', '  ', 'Tabanan', ''];

        $this->put(route('admin.settings.update'), $form)->assertSessionHasNoErrors();

        expect(Settings::bankAccounts())->toBe([])->and(Settings::regencies())->toBe(['Bangli', 'Tabanan']);
    });

    it('stores a cleared optional profile field as an empty string', function () {
        $form = settingsForm();
        $form['business_profile']['phone'] = '';

        $this->put(route('admin.settings.update'), $form)->assertSessionHasNoErrors();

        expect(Settings::get('business_profile.phone'))->toBe('');
    });

    it('validates', function (array $overrides, array $errors) {
        $form = settingsForm();
        foreach ($overrides as $key => $value) {
            data_set($form, $key, $value);
        }

        $this->put(route('admin.settings.update'), $form)->assertSessionHasErrors($errors);

        expect(Settings::regencies())->toBe(['Bangli', 'Karangasem', 'Tabanan']);
    })->with([
        'no business name' => [['business_profile.name' => ''], ['business_profile.name']],
        'bad email' => [['business_profile.email' => 'bukan-email'], ['business_profile.email']],
        'incomplete bank row' => [['bank_accounts.1.account_name' => ''], ['bank_accounts.1.account_name']],
        'letters in account no.' => [['bank_accounts.0.account_number' => 'ABC'], ['bank_accounts.0.account_number']],
        'no regency' => [['regencies' => ['', ' ']], ['regencies']],
        'duplicate regency' => [['regencies' => ['Bangli', 'bangli']], ['regencies.1']],
        'negative threshold' => [['low_stock_kg' => '-1'], ['low_stock_kg']],
        'zero days' => [['offer_valid_days' => '0'], ['offer_valid_days']],
        'too many days' => [['offer_valid_days' => '31'], ['offer_valid_days']],
    ]);

    it('shows a row error next to its row after a failed save', function () {
        $form = settingsForm();
        $form['bank_accounts'][1]['account_name'] = '';

        $this->from(route('admin.settings.index'))->put(route('admin.settings.update'), $form);

        $this->get(route('admin.settings.index'))
            ->assertSee('Pengaturan belum disimpan')
            ->assertSee('bank_accounts.1.account_name')
            ->assertSee('Bank Lain');
    });
});

describe('regencies feed the buyer forms', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.update'), settingsForm(['regencies' => ['Bangli', 'Gianyar']]))
            ->assertSessionHasNoErrors();
        auth()->logout();
        app()->forgetInstance(Settings::class);
    });

    it('offers the saved regencies on the register page and accepts them', function () {
        $this->get('/register')->assertSee('Gianyar')->assertDontSee('Karangasem');

        $this->post('/register', [
            'name' => 'Pembeli Gianyar', 'email' => 'gianyar@contoh.test', 'phone' => '081234567890',
            'regency' => 'Gianyar', 'address' => 'Jl. Contoh', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        expect(Customer::sole()->regency)->toBe('Gianyar');
    });

    it('rejects a regency that was removed', function () {
        $this->post('/register', [
            'name' => 'Pembeli', 'email' => 'x@contoh.test', 'phone' => '081234567890',
            'regency' => 'Karangasem', 'address' => 'Jl. Contoh', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors(['regency' => 'Pilih kabupaten dari daftar.']);
    });

    it('offers the saved regencies on the buyer profile', function () {
        $customer = Customer::factory()->withUser()->create(['regency' => 'Bangli']);

        $this->actingAs($customer->user)->get('/profile')->assertSee('Gianyar')->assertDontSee('Karangasem');
    });
});
