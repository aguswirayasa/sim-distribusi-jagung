<?php

use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class);

describe('kg()', function () {
    it('formats whole kilograms with Indonesian thousand separators', function () {
        expect(kg(12500))->toBe('12.500 kg')
            ->and(kg('12500.00'))->toBe('12.500 kg');
    });

    it('formats zero', fn () => expect(kg(0))->toBe('0 kg'));

    it('keeps decimals with a comma', function () {
        expect(kg('12500.50'))->toBe('12.500,5 kg')
            ->and(kg(0.25))->toBe('0,25 kg');
    });

    it('renders null as a dash', fn () => expect(kg(null))->toBe('—'));
});

describe('ton()', function () {
    it('converts kilograms to tons', function () {
        expect(ton(12500))->toBe('12,5 ton')
            ->and(ton('42000.00'))->toBe('42 ton');
    });

    it('formats zero', fn () => expect(ton(0))->toBe('0 ton'));

    it('rounds to two decimals', fn () => expect(ton(1234.5))->toBe('1,23 ton'));

    it('renders null as a dash', fn () => expect(ton(null))->toBe('—'));
});

describe('rupiah()', function () {
    it('formats whole rupiah without decimals', function () {
        expect(rupiah(87500000))->toBe('Rp 87.500.000')
            ->and(rupiah('87500000.00'))->toBe('Rp 87.500.000');
    });

    it('formats zero', fn () => expect(rupiah(0))->toBe('Rp 0'));

    it('shows cents only when present', fn () => expect(rupiah('1500.5'))->toBe('Rp 1.500,50'));

    it('formats negative amounts', fn () => expect(rupiah(-5000))->toBe('-Rp 5.000'));

    it('renders null as a dash', fn () => expect(rupiah(null))->toBe('—'));
});

describe('tanggal()', function () {
    it('formats a date with an Indonesian month', function () {
        expect(tanggal('2026-12-05'))->toBe('5 Des 2026')
            ->and(tanggal(Carbon::create(2026, 8, 17)))->toBe('17 Agt 2026');
    });

    it('renders null as a dash', fn () => expect(tanggal(null))->toBe('—'));
});

describe('waktu()', function () {
    it('formats a timestamp in WITA', function () {
        expect(waktu(Carbon::create(2026, 12, 5, 6, 30, 0, 'Asia/Makassar')))
            ->toBe('5 Des 2026, 06.30 WITA');
    });

    it('converts UTC timestamps to WITA', function () {
        expect(waktu('2026-12-04 22:30:00 UTC'))->toBe('5 Des 2026, 06.30 WITA');
    });

    it('renders null as a dash', fn () => expect(waktu(null))->toBe('—'));
});

it('uses Indonesian for validation and auth messages', function () {
    app()->setLocale('id');

    expect(__('auth.failed'))->toBe('Email atau kata sandi salah.')
        ->and(__('validation.required', ['attribute' => 'nama']))->toContain('wajib');
});
