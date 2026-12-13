<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\ShipmentService;
use App\Services\StockService;
use App\Support\Settings;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('20000', today(), null, $this->admin);
    $this->customer = Customer::factory()->withUser()->create(['name' => 'Made Penerima']);
    $this->order = Order::factory()->for($this->customer)->disetujui()->qty('8000')->create();
    $this->shipment = app(ShipmentService::class)->schedule(
        $this->order,
        Vehicle::factory()->capacity('10000')->create(['plate_number' => 'DK 1234 SJ']),
        Driver::factory()->create(['name' => 'Ketut Sopir']),
        today(),
        $this->admin,
    );
});

it('A-12 downloads the surat jalan as an A4 PDF', function () {
    $response = $this->actingAs($this->admin)->get(route('admin.shipments.pdf', $this->shipment));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload("surat-jalan-{$this->shipment->code}.pdf");

    $pdf = $response->getContent();
    expect($pdf)->toStartWith('%PDF-')
        // A4 is 595.28 × 841.89 pt.
        ->and($pdf)->toMatch('/MediaBox \[0(\.0+)? 0(\.0+)? 595\.2\d* 841\.8\d*\]/');
});

it('T6.6 embeds only a subset of the font, so the file stays small', function () {
    $pdf = $this->actingAs($this->admin)->get(route('admin.shipments.pdf', $this->shipment))->getContent();

    // A subset font's name gets a six-letter tag (e.g. SUBAAB+DejaVuSans); the whole DejaVu Sans made the file ~890 KB.
    expect(preg_match('#/BaseFont /[A-Z]{6}\+DejaVuSans#', $pdf))->toBe(1)
        ->and(strlen($pdf))->toBeLessThan(200_000);
});

it('renders the codes, customer, destination, qty, vehicle, driver and signature boxes', function () {
    $html = view('pdf.surat-jalan', [
        'shipment' => $this->shipment->load(['order.customer', 'vehicle', 'driver', 'scheduler']),
        'order' => $this->shipment->order,
        'business' => Settings::businessProfile(),
    ])->render();

    expect($html)
        ->toContain('Surat jalan')
        ->toContain($this->shipment->code)
        ->toContain('Pesanan '.$this->order->code)
        ->toContain('Made Penerima')
        ->toContain('Kab. '.$this->order->destination_regency)
        ->toContain('8.000 kg')
        ->toContain('DK 1234 SJ')
        ->toContain('Ketut Sopir')
        ->toContain('Pengirim')
        ->toContain('Pengemudi')
        ->toContain('Penerima')
        ->toContain('UD Prasetya');
});

it('shows the download button on the shipment page', function () {
    $this->actingAs($this->admin)->get(route('admin.shipments.show', $this->shipment))
        ->assertSee(route('admin.shipments.pdf', $this->shipment), false);
});

it('refuses a cancelled shipment with a message', function () {
    app(OrderWorkflow::class)->cancelByAdmin($this->order, $this->admin, 'Batal');

    $this->actingAs($this->admin)->get(route('admin.shipments.pdf', $this->shipment))
        ->assertRedirect(route('admin.shipments.show', $this->shipment))
        ->assertSessionHas('error');
});

it('is admin only', function () {
    $this->get(route('admin.shipments.pdf', $this->shipment))->assertRedirect(route('login'));
    $this->actingAs($this->customer->user)->get(route('admin.shipments.pdf', $this->shipment))->assertForbidden();
});
