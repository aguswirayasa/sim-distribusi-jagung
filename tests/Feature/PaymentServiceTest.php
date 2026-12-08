<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentDeleted;
use App\Events\PaymentRecorded;
use App\Exceptions\DomainRuleException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->service = app(PaymentService::class);
    // 10.000 kg × Rp 5.600 = Rp 56.000.000
    $this->order = Order::factory()->selesai('5600')->qty('10000')->create();
    $this->record = fn (string $amount, ?Order $order = null, ...$rest) => $this->service->record(
        $order ?? $this->order,
        $amount,
        $rest['date'] ?? today(),
        $rest['bank'] ?? 'BRI',
        $rest['ref'] ?? 'TRF001',
        $this->admin,
        $rest['proof'] ?? null,
        $rest['notes'] ?? null,
    );
});

describe('record (R7)', function () {
    it('starts as Belum bayar with the whole total as balance', function () {
        expect($this->service->summary($this->order))->toBe([
            'total' => '56000000.00',
            'paid' => '0.00',
            'balance' => '56000000.00',
            'status' => PaymentStatus::BelumBayar,
        ]);
    });

    it('BB-18 records a partial payment: Sebagian with the correct balance', function () {
        Event::fake([PaymentRecorded::class]);

        $payment = ($this->record)('20000000', notes: ' DP ');

        expect($payment->amount)->toBe('20000000.00')
            ->and($payment->bank_name)->toBe('BRI')
            ->and($payment->reference_no)->toBe('TRF001')
            ->and($payment->notes)->toBe('DP')
            ->and($payment->recorded_by)->toBe($this->admin->id)
            ->and($this->service->paid($this->order))->toBe('20000000.00')
            ->and($this->service->balance($this->order))->toBe('36000000.00')
            ->and($this->service->status($this->order))->toBe(PaymentStatus::Sebagian);

        Event::assertDispatched(PaymentRecorded::class, fn ($e) => $e->payment->is($payment) && $e->by->is($this->admin));
    });

    it('BB-20 pays the remainder: Lunas with no balance', function () {
        ($this->record)('20000000');
        ($this->record)('36000000');

        expect($this->service->status($this->order))->toBe(PaymentStatus::Lunas)
            ->and($this->service->balance($this->order))->toBe('0.00');
    });

    it('handles cents exactly with bcmath', function () {
        $order = Order::factory()->disetujui('5250.50')->qty('12345.67')->create(['total_amount' => '64820940.34']);

        ($this->record)('0.01', $order);
        ($this->record)('64820940.32', $order);

        expect($this->service->balance($order))->toBe('0.01')
            ->and($this->service->status($order))->toBe(PaymentStatus::Sebagian);

        ($this->record)('0.01', $order);
        expect($this->service->status($order))->toBe(PaymentStatus::Lunas);
    });

    it('BB-19 rejects an amount larger than the balance', function () {
        ($this->record)('50000000');

        expect(fn () => ($this->record)('6000000.01'))
            ->toThrow(DomainRuleException::class, 'Jumlah Rp 6.000.000,01 melebihi sisa tagihan pesanan '.$this->order->code.' (Rp 6.000.000)');

        expect(Payment::count())->toBe(1)->and($this->service->balance($this->order))->toBe('6000000.00');
    });

    it('BB-19 rejects any payment once the order is Lunas', function () {
        ($this->record)('56000000');

        expect(fn () => ($this->record)('1'))->toThrow(DomainRuleException::class, 'sudah lunas');
    });

    it('rejects zero or a negative amount', function (string $amount) {
        expect(fn () => ($this->record)($amount))->toThrow(DomainRuleException::class, 'harus lebih dari Rp 0');
    })->with(['0', '0.00', '-5000']);

    it('rejects a malformed amount', function () {
        expect(fn () => ($this->record)('12.345'))->toThrow(InvalidArgumentException::class);
    });

    it('rejects a payment date in the future', function () {
        expect(fn () => ($this->record)('1000', date: today()->addDay()))->toThrow(DomainRuleException::class, 'tidak boleh setelah hari ini');
    });

    it('only accepts payments for an order with a deal price', function (string $state) {
        $order = Order::factory()->{$state}()->create();

        expect(fn () => ($this->record)('1000', $order))->toThrow(DomainRuleException::class, 'belum punya harga kesepakatan');
        expect($this->service->status($order))->toBeNull()
            ->and($this->service->balance($order))->toBe('0.00');
    })->with(['menungguPenawaran', 'ditawarkan', 'ditolakPembeli', 'dibatalkan']);

    it('accepts a payment for each status that has a deal price', function (string $state) {
        $order = Order::factory()->{$state}()->qty('1000')->create();

        expect(($this->record)('1000', $order)->exists)->toBeTrue();
    })->with(['disetujui', 'dijadwalkan', 'dalamPengiriman', 'selesai']);

    it('still records money received for an order cancelled after acceptance', function () {
        $order = Order::factory()->disetujui('5000')->qty('1000')->create();
        $order->forceFill(['status' => OrderStatus::Dibatalkan])->save();

        expect(($this->record)('1000000', $order)->amount)->toBe('1000000.00');
    });

    it('stores the proof on the private local disk', function () {
        Storage::fake('local');

        $payment = ($this->record)('1000', proof: UploadedFile::fake()->image('bukti.jpg'));

        expect($payment->proof_path)->toStartWith("payment-proofs/{$this->order->id}/");
        Storage::disk('local')->assertExists($payment->proof_path);
        Storage::disk('public')->assertMissing($payment->proof_path);
    });

    it('leaves no proof file behind when the payment is refused', function () {
        Storage::fake('local');
        ($this->record)('56000000');

        expect(fn () => ($this->record)('1', proof: UploadedFile::fake()->image('bukti.jpg')))->toThrow(DomainRuleException::class);

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('keeps the proof of a committed payment when an after-commit listener throws (PR #6 Codex finding)', function () {
        Storage::fake('local');
        Event::listen(PaymentRecorded::class, fn () => throw new RuntimeException('Notifikasi gagal disimpan.'));

        expect(fn () => ($this->record)('1000', proof: UploadedFile::fake()->image('bukti.jpg')))
            ->toThrow(RuntimeException::class, 'Notifikasi gagal disimpan.');

        $payment = Payment::sole();
        expect($payment->proof_path)->not->toBeNull();
        Storage::disk('local')->assertExists($payment->proof_path);
    });

    it('inside a caller\'s transaction: keeps the proof when the outer commit\'s listener throws, drops it when refused', function () {
        Storage::fake('local');
        Event::listen(PaymentRecorded::class, fn () => throw new RuntimeException('Notifikasi gagal disimpan.'));

        expect(fn () => DB::transaction(fn () => ($this->record)('1000', proof: UploadedFile::fake()->image('bukti.jpg'))))
            ->toThrow(RuntimeException::class);
        Storage::disk('local')->assertExists(Payment::sole()->proof_path);

        expect(fn () => DB::transaction(fn () => ($this->record)('999999999', proof: UploadedFile::fake()->image('lain.jpg'))))
            ->toThrow(DomainRuleException::class);
        expect(Storage::disk('local')->allFiles())->toBe([Payment::sole()->proof_path]);
    });
});

describe('delete', function () {
    it('removes the proof only once the delete commits, even if a listener then throws', function () {
        Storage::fake('local');
        $first = ($this->record)('1000', proof: UploadedFile::fake()->image('satu.jpg'));
        $last = ($this->record)('2000', proof: UploadedFile::fake()->image('dua.jpg'));
        Event::listen(PaymentDeleted::class, fn () => throw new RuntimeException('Notifikasi gagal disimpan.'));

        // Refused (not the latest): nothing committed, so both files stay.
        expect(fn () => $this->service->delete($first, $this->admin))->toThrow(DomainRuleException::class);
        Storage::disk('local')->assertExists([$first->proof_path, $last->proof_path]);

        // Committed, then the listener throws: the row and its file are both gone, and the caller sees the error.
        expect(fn () => $this->service->delete($last, $this->admin))->toThrow(RuntimeException::class);
        expect(Payment::pluck('id')->all())->toBe([$first->id]);
        Storage::disk('local')->assertMissing($last->proof_path);
        Storage::disk('local')->assertExists($first->proof_path);
    });

    it('deletes only the latest payment, with its proof', function () {
        Storage::fake('local');
        Event::fake([PaymentDeleted::class]);
        $first = ($this->record)('10000000');
        $last = ($this->record)('5000000', proof: UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf'));

        expect(fn () => $this->service->delete($first, $this->admin))->toThrow(DomainRuleException::class, 'Hanya pembayaran terakhir');

        $this->service->delete($last, $this->admin);

        expect(Payment::pluck('id')->all())->toBe([$first->id])
            ->and($this->service->paid($this->order))->toBe('10000000.00');
        Storage::disk('local')->assertMissing($last->proof_path);
        Event::assertDispatched(PaymentDeleted::class, fn ($e) => $e->payment->id === $last->id);

        // The earlier one is now the latest and may go too.
        $this->service->delete($first, $this->admin);
        expect($this->service->status($this->order))->toBe(PaymentStatus::BelumBayar);
    });
});

describe('computed figures for lists', function () {
    it('receivables lists orders that still owe, never cancelled or paid ones', function () {
        $partly = Order::factory()->dalamPengiriman('5000')->qty('2000')->create();
        ($this->record)('4000000', $partly);
        $paid = Order::factory()->selesai('5000')->qty('1000')->create();
        ($this->record)('5000000', $paid);
        $cancelled = Order::factory()->disetujui('5000')->qty('1000')->create();
        $cancelled->forceFill(['status' => OrderStatus::Dibatalkan])->save();
        $noPrice = Order::factory()->ditawarkan()->create();

        $rows = PaymentService::receivables()->orderBy('id')->get();

        expect($rows->pluck('id')->all())->toBe([$this->order->id, $partly->id])
            ->and($this->service->paid($rows[1]))->toBe('4000000.00')
            ->and($this->service->balance($rows[1]))->toBe('6000000.00')
            ->and($this->service->outstandingTotal())->toBe('62000000.00')
            ->and($this->service->outstandingTotal($partly->customer))->toBe('6000000.00')
            ->and($this->service->outstandingTotal(Customer::factory()->create()))->toBe('0.00')
            ->and($rows->pluck('id'))->not->toContain($paid->id, $cancelled->id, $noPrice->id);
    });

    it('withPaid adds paid_amount that matches the per-order sum', function () {
        ($this->record)('1234567.89');

        $row = PaymentService::withPaid(Order::whereKey($this->order->id))->first();

        expect($this->service->paid($row))->toBe('1234567.89')
            ->and($this->service->summary($row)['status'])->toBe(PaymentStatus::Sebagian);
    });

    it('never stores paid, balance or status on the order', function () {
        expect(Schema::getColumnListing('orders'))
            ->not->toContain('paid_amount', 'balance', 'payment_status');
    });
});
