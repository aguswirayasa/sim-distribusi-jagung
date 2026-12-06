<?php

use App\Enums\StockMovementType;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use App\Support\Settings;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->stock = app(StockService::class);
});

describe('access', function () {
    it('redirects a guest to login', function () {
        $this->get('/admin/persediaan')->assertRedirect(route('login'));
        $this->post('/admin/persediaan/masuk', ['qty_kg' => 10])->assertRedirect(route('login'));
    });

    it('returns 403 to a buyer', function () {
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->get(route('admin.stock.index'))->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.stock.in.store'), ['qty_kg' => 10, 'moved_at' => today()->toDateString()])->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.stock.adjustments.store'), [])->assertForbidden();

        expect(StockMovement::count())->toBe(0);
    });

    it('shows the page to an admin', function () {
        $this->actingAs($this->admin)->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee('Stok tersedia')
            ->assertSee('Belum ada catatan stok');
    });
});

describe('summary', function () {
    it('shows the same three figures as StockService', function () {
        $this->stock->recordIn('20000.50', today(), 'Petani A', $this->admin);
        $this->stock->recordIn('5000', today(), 'Petani B', $this->admin);
        $this->stock->recordAdjustment('-500.25', 'Susut', $this->admin);
        Order::factory()->disetujui()->create(['qty_kg' => '8000']);
        Order::factory()->dijadwalkan()->create(['qty_kg' => '1500']);
        Order::factory()->menungguPenawaran()->create(['qty_kg' => '99999']);

        $summary = $this->stock->summary();
        expect($summary)->toBe(['on_hand' => '24500.25', 'allocated' => '9500.00', 'available' => '15000.25']);

        $this->actingAs($this->admin)->get(route('admin.stock.index'))
            ->assertSeeInOrder(['Stok tersedia', '15.000,25', 'Di gudang', '24.500,25', 'Dialokasikan', '9.500'])
            ->assertSee(ton($summary['available']));
    });

    it('shows the low-stock chip below the Settings threshold only', function () {
        Settings::set('low_stock_kg', '5000');
        $this->stock->recordIn('4999', today(), null, $this->admin);

        $this->actingAs($this->admin)->get(route('admin.stock.index'))->assertSee('Stok menipis');

        $this->stock->recordIn('1', today(), null, $this->admin);

        $this->actingAs($this->admin)->get(route('admin.stock.index'))->assertDontSee('Stok menipis');
    });
});

describe('ledger', function () {
    it('lists movements and filters them by type and date', function () {
        StockMovement::factory()->in(1000)->create(['moved_at' => '2026-12-01', 'source_note' => 'Masuk awal bulan', 'recorded_by' => $this->admin->id]);
        StockMovement::factory()->in(2000)->create(['moved_at' => '2026-12-04', 'source_note' => 'Masuk kemarin', 'recorded_by' => $this->admin->id]);
        StockMovement::factory()->adjustment('-300')->create(['moved_at' => '2026-12-04', 'source_note' => 'Susut gudang', 'recorded_by' => $this->admin->id]);

        $this->actingAs($this->admin);

        $this->get(route('admin.stock.index'))
            ->assertSeeInOrder(['Susut gudang', 'Masuk kemarin', 'Masuk awal bulan'])
            ->assertSee('−300 kg')
            ->assertSee('+2.000 kg');

        $this->get(route('admin.stock.index', ['jenis' => 'adjustment']))
            ->assertSee('Susut gudang')->assertDontSee('Masuk kemarin');

        $this->get(route('admin.stock.index', ['dari' => '2026-12-02', 'sampai' => '2026-12-05']))
            ->assertSee('Masuk kemarin')->assertDontSee('Masuk awal bulan');

        $this->get(route('admin.stock.index', ['jenis' => 'in', 'sampai' => '2026-12-02']))
            ->assertSee('Masuk awal bulan')->assertDontSee('Masuk kemarin')->assertDontSee('Susut gudang');
    });

    it('ignores invalid filters with a notice instead of failing', function () {
        StockMovement::factory()->in(1000)->create(['source_note' => 'Masuk', 'recorded_by' => $this->admin->id]);

        $this->actingAs($this->admin)
            ->get(route('admin.stock.index', ['jenis' => 'hilang', 'dari' => 'kemarin']))
            ->assertOk()
            ->assertSee('Sebagian filter tidak valid')
            ->assertSee('Masuk');
    });
});

describe('stock in', function () {
    it('BB-12 records stock in and raises on hand and available', function () {
        $this->actingAs($this->admin)
            ->post(route('admin.stock.in.store'), [
                'qty_kg' => '12500.5',
                'moved_at' => today()->toDateString(),
                'source_note' => 'Beli dari petani, Desa Contoh',
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHas('success', 'Stok masuk 12.500,5 kg dicatat.');

        $movement = StockMovement::sole();
        expect($movement->type)->toBe(StockMovementType::In)
            ->and($movement->recorded_by)->toBe($this->admin->id)
            ->and($this->stock->onHand())->toBe('12500.50')
            ->and($this->stock->available())->toBe('12500.50');
    });

    it('rejects bad input', function (array $input, string $field) {
        $this->actingAs($this->admin)
            ->post(route('admin.stock.in.store'), [...['qty_kg' => '100', 'moved_at' => today()->toDateString(), '_form' => 'in'], ...$input])
            ->assertSessionHasErrors($field);

        expect(StockMovement::count())->toBe(0);
    })->with([
        'zero' => [['qty_kg' => '0'], 'qty_kg'],
        'negative' => [['qty_kg' => '-10'], 'qty_kg'],
        'text' => [['qty_kg' => 'sepuluh'], 'qty_kg'],
        'three decimals' => [['qty_kg' => '1.234'], 'qty_kg'],
        'future date' => [['moved_at' => '2099-01-01'], 'moved_at'],
        'no date' => [['moved_at' => ''], 'moved_at'],
    ]);

    it('reopens the stock-in modal with the error', function () {
        $this->actingAs($this->admin)
            ->from(route('admin.stock.index'))
            ->post(route('admin.stock.in.store'), ['_form' => 'in', 'qty_kg' => '0', 'moved_at' => today()->toDateString()]);

        $html = $this->get(route('admin.stock.index'))->getContent();

        expect($html)->toContain('Jumlah harus lebih dari 0 kg.')
            ->and(preg_match('/x-data="\{\s*show: true,/', $html))->toBe(1);
    });
});

describe('adjustment', function () {
    it('records a reduction and an increase', function () {
        $this->stock->recordIn('10000', today(), null, $this->admin);
        $this->actingAs($this->admin);

        $this->post(route('admin.stock.adjustments.store'), [
            'direction' => 'kurang', 'adjustment_kg' => '250.5', 'adjustment_date' => today()->toDateString(), 'adjustment_note' => 'Susut',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->post(route('admin.stock.adjustments.store'), [
            'direction' => 'tambah', 'adjustment_kg' => '50', 'adjustment_date' => today()->toDateString(), 'adjustment_note' => 'Hitung ulang',
        ])->assertSessionHasNoErrors();

        expect(StockMovement::ofType(StockMovementType::Adjustment)->orderBy('id')->pluck('qty_kg')->all())->toBe(['-250.50', '50.00'])
            ->and($this->stock->onHand())->toBe('9799.50');
    });

    it('shows a validation error, not a 500, when it would go below allocated', function () {
        $this->stock->recordIn('10000', today(), null, $this->admin);
        Order::factory()->disetujui()->create(['qty_kg' => '8000']);

        $this->actingAs($this->admin)
            ->from(route('admin.stock.index'))
            ->post(route('admin.stock.adjustments.store'), [
                '_form' => 'adjustment', 'direction' => 'kurang', 'adjustment_kg' => '2500',
                'adjustment_date' => today()->toDateString(), 'adjustment_note' => 'Rusak',
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHasErrors(['adjustment_kg' => 'Penyesuaian ditolak: stok di gudang akan menjadi 7.500 kg, lebih kecil dari stok yang sudah dialokasikan (8.000 kg).']);

        expect(StockMovement::ofType(StockMovementType::Adjustment)->count())->toBe(0)
            ->and($this->stock->onHand())->toBe('10000.00');

        $this->get(route('admin.stock.index'))->assertSee('lebih kecil dari stok yang sudah dialokasikan');
    });

    it('requires a direction, an amount and a reason', function () {
        $this->actingAs($this->admin)
            ->post(route('admin.stock.adjustments.store'), ['direction' => 'naik', 'adjustment_kg' => '0', 'adjustment_date' => today()->toDateString(), 'adjustment_note' => ''])
            ->assertSessionHasErrors(['direction', 'adjustment_kg', 'adjustment_note']);
    });
});
