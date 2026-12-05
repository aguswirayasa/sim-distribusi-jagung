<?php

use App\Models\Setting;
use App\Support\Settings;

it('returns typed defaults when nothing is stored', function () {
    expect(Settings::offerValidDays())->toBe(2)
        ->and(Settings::regencies())->toBe(['Bangli', 'Karangasem', 'Tabanan'])
        ->and(Settings::bankAccounts())->toBe([])
        ->and(Settings::lowStockKg())->toBe('5000.00')
        ->and(Settings::businessProfile()['name'])->toBe('UD Prasetya')
        ->and(Settings::get('business_profile.address'))->toContain('Sumbawa')
        ->and(Setting::count())->toBe(0);
});

it('stores values and reads them back', function () {
    Settings::set('regencies', ['Bangli', 'Tabanan', 'Gianyar']);
    Settings::set('bank_accounts', [['bank' => 'BRI', 'account_number' => '0000-01', 'account_name' => 'UD Prasetya']]);

    expect(Settings::regencies())->toBe(['Bangli', 'Tabanan', 'Gianyar'])
        ->and(Settings::get('bank_accounts.0.bank'))->toBe('BRI')
        ->and(Setting::count())->toBe(2);

    Settings::set('regencies', ['Bangli']);

    expect(Settings::regencies())->toBe(['Bangli'])
        ->and(Setting::count())->toBe(2);
});

it('coerces form input to the type of the default', function () {
    Settings::setMany(['offer_valid_days' => '3', 'low_stock_kg' => '7500']);

    expect(Settings::offerValidDays())->toBe(3)
        ->and(Settings::lowStockKg())->toBe('7500.00')
        ->and(Setting::where('key', 'offer_valid_days')->value('value'))->toBe(3);
});

it('merges the business profile with its defaults', function () {
    Settings::set('business_profile', ['phone' => '080000000000']);

    expect(Settings::businessProfile())
        ->toMatchArray(['name' => 'UD Prasetya', 'phone' => '080000000000']);
});

it('returns the given default for an unknown key and keeps unknown keys it was given', function () {
    expect(Settings::get('nope', 'x'))->toBe('x');

    Settings::set('extra', ['a' => 1]);

    expect(Settings::get('extra.a'))->toBe(1)
        ->and(Settings::all())->toHaveKeys(array_keys(Settings::DEFAULTS))
        ->and(Settings::all())->not->toHaveKey('extra');
});
