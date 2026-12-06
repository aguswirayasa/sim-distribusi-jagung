<?php

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentDeleted;
use App\Notifications\PaymentRecorded;
use App\Services\PaymentService;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->otherAdmin = User::factory()->admin()->create();
    $this->customer = Customer::factory()->withUser()->create(['name' => 'Komang Bayar', 'business_name' => 'UD Pakan Uji']);
    $this->buyer = $this->customer->user;
    $this->otherCustomer = Customer::factory()->withUser()->create(['name' => 'Wayan Lain']);
    $this->bystander = $this->otherCustomer->user;
    // 10.000 kg × Rp 5.600 = Rp 56.000.000
    $this->order = Order::factory()->for($this->customer)->selesai('5600')->qty('10000')->create();
    $this->service = app(PaymentService::class);
    $this->post = fn (array $data = []) => $this->actingAs($this->admin)->post(route('admin.payments.store'), $data + [
        '_form' => 'payment',
        'order_id' => $this->order->id,
        'amount' => '20.000.000',
        'paid_at' => today()->toDateString(),
        'bank_name' => 'BRI',
        'reference_no' => 'TRF-1',
    ]);
    $this->everyone = fn () => [$this->admin, $this->otherAdmin, $this->buyer, $this->bystander];
});

describe('access', function () {
    it('redirects a guest to login', function () {
        $payment = Payment::factory()->for($this->order)->create();

        $this->get(route('admin.payments.index'))->assertRedirect(route('login'));
        $this->post(route('admin.payments.store'))->assertRedirect(route('login'));
        $this->delete(route('admin.payments.destroy', $payment))->assertRedirect(route('login'));
        $this->get(route('admin.payments.proof', $payment))->assertRedirect(route('login'));
        $this->get(route('buyer.payments.proof', $payment))->assertRedirect(route('login'));
    });

    it('returns 403 to a buyer on the admin pages', function () {
        $payment = Payment::factory()->for($this->order)->create();
        $this->actingAs($this->buyer);

        $this->get(route('admin.payments.index'))->assertForbidden();
        $this->post(route('admin.payments.store'), ['order_id' => $this->order->id, 'amount' => '1'])->assertForbidden();
        $this->delete(route('admin.payments.destroy', $payment))->assertForbidden();
        $this->get(route('admin.payments.proof', $payment))->assertForbidden();

        expect(Payment::count())->toBe(1);
    });

    it('shows the page and the Pembayaran menu item to an admin', function () {
        $this->actingAs($this->admin)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.payments.index').'"', false);
    });
});

describe('outstanding balances (A-09)', function () {
    it('groups what is owed by customer and order, with computed figures', function () {
        $second = Order::factory()->for($this->customer)->dalamPengiriman('5000')->qty('2000')->create(); // Rp 10.000.000
        $this->service->record($this->order, '20000000', today(), 'BRI', null, $this->admin);
        $paidOff = Order::factory()->for($this->otherCustomer)->selesai('5000')->qty('1000')->create();
        $this->service->record($paidOff, '5000000', today(), 'BNI', null, $this->admin);
        $owing = Order::factory()->for($this->otherCustomer)->disetujui('5000')->qty('400')->create(); // Rp 2.000.000
        $notAccepted = Order::factory()->for($this->otherCustomer)->ditawarkan()->create();

        $response = $this->actingAs($this->admin)->get(route('admin.payments.index'));

        $response->assertOk()
            ->assertSee('Rp 48.000.000') // total outstanding: 36 + 10 + 2 million
            ->assertSee('3 pesanan belum lunas')
            ->assertSeeInOrder(['Komang Bayar', 'Rp 46.000.000', 'Wayan Lain', 'Rp 2.000.000']); // largest balance first

        $html = $response->getContent();
        $outstanding = substr($html, strpos($html, 'Sisa tagihan per pelanggan'), strpos($html, 'Riwayat pembayaran') - strpos($html, 'Sisa tagihan per pelanggan'));

        expect($outstanding)
            ->toContain($this->order->code)->toContain($second->code)->toContain($owing->code)
            ->toContain('Rp 56.000.000')->toContain('Rp 20.000.000')->toContain('Rp 36.000.000')
            ->toContain('Sebagian')->toContain('Belum bayar')
            ->not->toContain($paidOff->code)
            ->not->toContain($notAccepted->code);
    });

    it('lists the payment history with a proof link', function () {
        Storage::fake('local');
        $payment = $this->service->record($this->order, '1000000', today(), 'Mandiri', 'REF-9', $this->admin, UploadedFile::fake()->image('b.jpg'));

        $this->actingAs($this->admin)->get(route('admin.payments.index'))
            ->assertSee('Riwayat pembayaran')
            ->assertSee('REF-9')
            ->assertSee(route('admin.payments.proof', $payment), false);
    });

    it('fills in the customer balance on the admin customer page (T2.1 placeholder)', function () {
        $this->service->record($this->order, '6000000', today(), 'BRI', null, $this->admin);

        $this->actingAs($this->admin)->get(route('admin.customers.show', $this->customer))
            ->assertSee('Sisa tagihan')
            ->assertSee('Rp 50.000.000')
            ->assertSee('1 pesanan belum lunas')
            ->assertDontSee('Tampil setelah fitur pembayaran aktif');

        $this->actingAs($this->admin)->get(route('admin.customers.show', $this->otherCustomer))
            ->assertSee('Rp 0')->assertSee('Tidak ada tagihan terbuka.');
    });
});

describe('record payment', function () {
    it('BB-18 records a partial payment from the modal (thousand dots accepted)', function () {
        Storage::fake('local');

        ($this->post)(['proof' => UploadedFile::fake()->image('bukti.png'), 'payment_notes' => 'DP pertama'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Pembayaran Rp 20.000.000 untuk {$this->order->code} dicatat. Sisa tagihan Rp 36.000.000.");

        $payment = Payment::sole();
        expect($payment->amount)->toBe('20000000.00')
            ->and($payment->notes)->toBe('DP pertama')
            ->and($this->service->status($this->order))->toBe(PaymentStatus::Sebagian);
        Storage::disk('local')->assertExists($payment->proof_path);
    });

    it('BB-20 says the order is paid off after the remainder', function () {
        ($this->post)();

        ($this->post)(['amount' => 'Rp 36.000.000'])
            ->assertSessionHas('success', "Pembayaran Rp 36.000.000 untuk {$this->order->code} dicatat. Pesanan sudah lunas.");
        expect($this->service->status($this->order))->toBe(PaymentStatus::Lunas);
    });

    it('BB-19 shows a validation error when the amount is above the balance', function () {
        ($this->post)(['amount' => '56000000,01'])
            ->assertSessionHasErrors(['amount' => "Jumlah Rp 56.000.000,01 melebihi sisa tagihan pesanan {$this->order->code} (Rp 56.000.000)."]);

        expect(Payment::count())->toBe(0);
    });

    it('shows a validation error, not a 500, for an order without a deal price', function () {
        $order = Order::factory()->for($this->customer)->ditawarkan()->create();

        ($this->post)(['order_id' => $order->id])->assertSessionHasErrors(['amount' => "Pesanan {$order->code} belum punya harga kesepakatan, jadi belum ada yang perlu dibayar."]);
    });

    it('validates the fields', function (array $data, string $field) {
        ($this->post)($data)->assertSessionHasErrors($field);
        expect(Payment::count())->toBe(0);
    })->with([
        'zero' => [['amount' => '0'], 'amount'],
        'negative' => [['amount' => '-1000'], 'amount'],
        'text' => [['amount' => 'dua juta'], 'amount'],
        'three decimals' => [['amount' => '1000,555'], 'amount'],
        'future date' => [['paid_at' => '2999-01-01'], 'paid_at'],
        'no bank' => [['bank_name' => ''], 'bank_name'],
    ]);

    it('only accepts an image or PDF up to 4 MB as proof', function () {
        Storage::fake('local');

        ($this->post)(['proof' => UploadedFile::fake()->create('bukti.exe', 10, 'application/octet-stream')])
            ->assertSessionHasErrors(['proof' => 'Bukti transfer harus berupa gambar JPG, PNG, WEBP atau PDF.']);
        ($this->post)(['proof' => UploadedFile::fake()->create('bukti.html', 10, 'text/html')])->assertSessionHasErrors('proof');
        ($this->post)(['proof' => UploadedFile::fake()->image('besar.jpg')->size(4097)])
            ->assertSessionHasErrors(['proof' => 'Bukti transfer paling besar 4 MB.']);

        ($this->post)(['proof' => UploadedFile::fake()->create('bukti.pdf', 300, 'application/pdf')])->assertSessionHasNoErrors();
        expect(Payment::sole()->proof_path)->toEndWith('.pdf');
    });

    it('reopens the modal on the same order after an error', function () {
        $this->actingAs($this->admin)
            ->from(route('admin.payments.index'))
            ->post(route('admin.payments.store'), ['_form' => 'payment', 'order_id' => $this->order->id, 'amount' => '0', 'paid_at' => today()->toDateString(), 'bank_name' => 'BRI'])
            ->assertRedirect(route('admin.payments.index'));

        $this->get(route('admin.payments.index'))
            ->assertSee('Jumlah pembayaran harus lebih dari Rp 0.')
            ->assertSee('show: true', false)
            ->assertSee('value="'.$this->order->id.'"', false);
    });
});

describe('admin order page', function () {
    it('shows paid, balance and status, and a record button while something is owed', function () {
        $this->service->record($this->order, '20000000', today(), 'BRI', 'TRF-7', $this->admin);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $this->order))
            ->assertSee('Pembayaran')
            ->assertSee('Rp 36.000.000')
            ->assertSee('TRF-7')
            ->assertSee('Catat pembayaran')
            ->assertSee('Simpan pembayaran')
            ->assertSee('Hapus pembayaran?');
    });

    it('shows no payment card before a deal price exists', function () {
        $order = Order::factory()->for($this->customer)->ditawarkan()->create();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertDontSee('Simpan pembayaran');
    });

    it('deletes only the latest payment', function () {
        $first = $this->service->record($this->order, '10000000', today(), 'BRI', null, $this->admin);
        $last = $this->service->record($this->order, '5000000', today(), 'BRI', null, $this->admin);
        $this->actingAs($this->admin)->from(route('admin.orders.show', $this->order));

        $this->delete(route('admin.payments.destroy', $first))
            ->assertRedirect(route('admin.orders.show', $this->order))
            ->assertSessionHas('error', "Hanya pembayaran terakhir pesanan {$this->order->code} yang dapat dihapus.");

        $this->delete(route('admin.payments.destroy', $last))->assertSessionHas('success');
        expect(Payment::pluck('id')->all())->toBe([$first->id]);
    });
});

describe('proof images', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->payment = $this->service->record($this->order, '1000000', today(), 'BRI', null, $this->admin, UploadedFile::fake()->image('bukti.jpg'));
    });

    it('serves the proof to an admin', function () {
        $this->actingAs($this->admin)->get(route('admin.payments.proof', $this->payment))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');
    });

    it('serves the proof to the buyer who owns the order', function () {
        $this->actingAs($this->buyer)->get(route('buyer.payments.proof', $this->payment))->assertOk();
    });

    it("keeps another buyer out of someone else's proof", function () {
        $this->actingAs($this->bystander)->get(route('buyer.payments.proof', $this->payment))->assertForbidden();
    });

    it('is not reachable through a public URL', function () {
        expect(Storage::disk('public')->exists($this->payment->proof_path))->toBeFalse()
            ->and(config('filesystems.disks.local.root'))->not->toContain('public');
    });

    it('returns 404 for a payment without a proof', function () {
        $plain = Payment::factory()->for(Order::factory()->for($this->customer)->disetujui())->create();

        $this->actingAs($this->buyer)->get(route('buyer.payments.proof', $plain))->assertNotFound();
    });
});

describe('buyer order page (B-07)', function () {
    it('shows payments, the balance and the bank accounts from Settings', function () {
        Settings::set('bank_accounts', [['bank' => 'BRI', 'account_number' => '0000-01-000000-50-0', 'account_name' => 'UD Prasetya Demo']]);
        Storage::fake('local');
        $payment = $this->service->record($this->order, '20000000', today(), 'BCA', 'REF-55', $this->admin, UploadedFile::fake()->image('b.jpg'));

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertOk()
            ->assertSee('Pembayaran')
            ->assertSee('Sebagian')
            ->assertSeeInOrder(['Total', 'Rp 56.000.000', 'Sudah dibayar', 'Rp 20.000.000', 'Sisa tagihan', 'Rp 36.000.000'])
            ->assertSee('REF-55')
            ->assertSee(route('buyer.payments.proof', $payment), false)
            ->assertSee('Transfer ke rekening')
            ->assertSee('0000-01-000000-50-0')
            ->assertSee('a.n. UD Prasetya Demo');
    });

    it('hides the bank accounts once the order is paid off', function () {
        $this->service->record($this->order, '56000000', today(), 'BRI', null, $this->admin);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertSee('Lunas')->assertDontSee('Transfer ke rekening');
    });

    it('shows nothing about payments before a deal price', function () {
        $order = Order::factory()->for($this->customer)->menungguPenawaran()->create();

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $order))->assertDontSee('Sisa tagihan');
    });
});

describe('notifications (B-08)', function () {
    it('tells only the buyer when a payment is recorded', function () {
        Notification::fake();

        ($this->post)();

        assertOnlyNotified(PaymentRecorded::class, [$this->buyer], ($this->everyone)());
        Notification::assertSentTo($this->buyer, PaymentRecorded::class, function (PaymentRecorded $n) {
            $data = $n->toArray($this->buyer);

            return $data['title'] === "Pembayaran {$this->order->code} dicatat"
                && $data['body'] === 'Rp 20.000.000 diterima tanggal '.tanggal(today()).'. Sisa tagihan Rp 36.000.000.'
                && $data['route'] === 'buyer.orders.show';
        });
    });

    it('says "lunas" in the notification for the last payment', function () {
        $this->service->record($this->order, '50000000', today(), 'BRI', null, $this->admin);
        Notification::fake();

        $this->service->record($this->order, '6000000', today(), 'BRI', null, $this->admin);

        Notification::assertSentTo($this->buyer, PaymentRecorded::class, fn ($n) => str_ends_with($n->toArray($this->buyer)['body'], 'Pesanan sudah lunas. Terima kasih.'));
    });

    it('tells only the buyer when a payment is deleted', function () {
        $payment = $this->service->record($this->order, '6000000', today(), 'BRI', null, $this->admin);
        Notification::fake();

        $this->service->delete($payment, $this->admin);

        assertOnlyNotified(PaymentDeleted::class, [$this->buyer], ($this->everyone)());
        Notification::assertSentTo($this->buyer, PaymentDeleted::class, fn ($n) => str_contains($n->toArray($this->buyer)['body'], 'Sisa tagihan sekarang Rp 56.000.000'));
    });

    it('sends nothing when the payment is refused', function () {
        Notification::fake();

        ($this->post)(['amount' => '99.000.000']);

        Notification::assertNothingSent();
    });
});
