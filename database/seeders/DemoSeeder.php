<?php

namespace Database\Seeders;

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\ShipmentStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PriceOffer;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PaymentService;
use App\Services\StockService;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Demo data for local development and the skripsi demo, so every screen in
 * M2–M5 has something to show: 6 buyers, 2 vehicles, 2 drivers, a stock
 * ledger, and orders in every OrderStatus with their offers, shipments,
 * status logs and payments.
 *
 * Every row is marked DATA DEMO. Names, phone numbers (0800…), e-mails
 * (@demo.test) and plates are made up.
 *
 * Safe to re-run: it does nothing when demo customers already exist, and it
 * runs in one transaction, so a failed run leaves nothing behind.
 * Buyers log in with SEED_DEMO_PASSWORD, or SEED_ADMIN_PASSWORD when unset.
 */
class DemoSeeder extends Seeder
{
    public const MARKER = 'DATA DEMO';

    private User $admin;

    /** @var array<int, Customer> */
    private array $customers = [];

    /** @var array<int, Vehicle> */
    private array $vehicles = [];

    /** @var array<int, Driver> */
    private array $drivers = [];

    public function __construct(private StockService $stock) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoSeeder skipped: never seed demo data in production.');

            return;
        }

        if (Customer::where('notes', self::MARKER)->exists()) {
            $this->command?->info('Demo data already present; nothing to do.');

            return;
        }

        $this->admin = User::where('role', Role::Admin)->orderBy('id')->first()
            ?? throw new RuntimeException('Run AdminSeeder before DemoSeeder.');

        DB::transaction(function () {
            $this->settings();
            $this->buyers();
            $this->fleet();
            $this->stockIn();
            $this->orders();
        });

        $this->command?->info('Demo data seeded (DATA DEMO).');
    }

    private function settings(): void
    {
        if (Settings::bankAccounts() === []) {
            Settings::set('bank_accounts', [
                ['bank' => 'Bank Demo', 'account_number' => '0000-0000-0000', 'account_name' => 'UD Prasetya (DATA DEMO)'],
            ]);
        }
    }

    private function buyers(): void
    {
        $password = (string) (env('SEED_DEMO_PASSWORD') ?: env('SEED_ADMIN_PASSWORD', ''));

        if ($password === '') {
            throw new RuntimeException('Set SEED_DEMO_PASSWORD or SEED_ADMIN_PASSWORD before seeding demo buyers.');
        }

        $buyers = [
            1 => ['Komang Ayu Demo', 'UD Pakan Sari Demo', 'Bangli', 'Jl. Demo Kintamani No. 1, Bangli'],
            2 => ['Wayan Sudira Demo', 'Peternakan Ayam Giri Demo', 'Tabanan', 'Jl. Demo Kediri No. 2, Tabanan'],
            3 => ['Made Arsana Demo', null, 'Karangasem', 'Br. Demo, Kec. Abang, Karangasem'],
            4 => ['Nyoman Sari Demo', 'CV Pakan Ternak Demo', 'Tabanan', 'Jl. Demo Marga No. 4, Tabanan'],
            5 => ['Ketut Rai Demo', 'Toko Tani Demo Jaya', 'Bangli', 'Jl. Demo Susut No. 5, Bangli'],
            6 => ['Putu Eka Demo', 'Kelompok Ternak Demo Lestari', 'Karangasem', 'Br. Demo, Kec. Bebandem, Karangasem'],
        ];

        foreach ($buyers as $n => [$name, $business, $regency, $address]) {
            $user = User::firstOrNew(['email' => "pembeli{$n}@demo.test"]);
            $user->forceFill([
                'name' => $name,
                'password' => $password,
                'role' => Role::Pembeli,
                'email_verified_at' => now(),
            ])->save();

            $this->customers[$n] = Customer::create([
                'user_id' => $user->id,
                'name' => $name,
                'business_name' => $business,
                'phone' => sprintf('0800000000%02d', $n),
                'regency' => $regency,
                'address' => $address,
                'notes' => self::MARKER,
            ]);
        }
    }

    private function fleet(): void
    {
        $this->vehicles[1] = Vehicle::create([
            'plate_number' => 'EA 9001 DM', 'type' => 'Truk engkel', 'capacity_kg' => '8000.00', 'notes' => self::MARKER,
        ]);
        $this->vehicles[2] = Vehicle::create([
            'plate_number' => 'EA 9002 DM', 'type' => 'Truk tronton', 'capacity_kg' => '15000.00', 'notes' => self::MARKER,
        ]);
        // Free for the approved orders, so the schedule → dispatch → complete flow can be tried.
        $this->vehicles[3] = Vehicle::create([
            'plate_number' => 'EA 9003 DM', 'type' => 'Truk engkel', 'capacity_kg' => '10000.00', 'notes' => self::MARKER,
        ]);

        $this->drivers[1] = Driver::create([
            'name' => 'Ketut Sopir Demo', 'phone' => '080000000101', 'license_number' => 'DEMO-0001', 'notes' => self::MARKER,
        ]);
        $this->drivers[2] = Driver::create([
            'name' => 'Nyoman Sopir Demo', 'phone' => '080000000102', 'license_number' => 'DEMO-0002', 'notes' => self::MARKER,
        ]);
        $this->drivers[3] = Driver::create([
            'name' => 'Gede Sopir Demo', 'phone' => '080000000103', 'license_number' => 'DEMO-0003', 'notes' => self::MARKER,
        ]);
    }

    /** In → on hand 99,850 kg before deliveries; 59,350 kg after the four that left. */
    private function stockIn(): void
    {
        $note = self::MARKER.': beli dari petani, Desa Menini';

        $this->stock->recordIn('40000.00', $this->daysAgo(30), $note, $this->admin);
        $this->stock->recordIn('35000.00', $this->daysAgo(20), $note, $this->admin);
        $this->stock->recordIn('25000.00', $this->daysAgo(7), $note, $this->admin);
        $this->stock->recordAdjustment('-150.00', self::MARKER.': susut timbangan', $this->admin, $this->daysAgo(5));
    }

    /** Created oldest first, so the ORD codes follow the dates. */
    private function orders(): void
    {
        // Delivered and fully paid.
        $order = $this->order(1, '8000', 28, OrderStatus::Selesai, '5200', approvedDaysAgo: 26);
        $this->shipment($order, 1, 1, departedDaysAgo: 25, deliveredDaysAgo: 24);
        $this->payment($order, '20000000', 24);
        $this->payment($order, '21600000', 15);

        // Delivered, partly paid.
        $order = $this->order(2, '12000', 20, OrderStatus::Selesai, '5150', approvedDaysAgo: 19);
        $this->shipment($order, 2, 2, departedDaysAgo: 18, deliveredDaysAgo: 17);
        $this->payment($order, '30000000', 16, withProof: true);

        // Closed by the admin after the buyer rejected the offer.
        $order = $this->order(2, '6000', 14, OrderStatus::Dibatalkan);
        $this->offer($order, '5500', OfferStatus::Rejected, sentDaysAgo: 13, rejectReason: 'Sudah beli di tempat lain.');
        $order->forceFill([
            'cancelled_at' => $this->daysAgo(12), 'cancelled_by' => $this->admin->id, 'cancel_reason' => 'Pembeli tidak melanjutkan.',
        ])->save();

        // Delivered, not paid yet.
        $order = $this->order(3, '6500', 12, OrderStatus::Selesai, '5300', approvedDaysAgo: 11);
        $this->shipment($order, 1, 2, departedDaysAgo: 10, deliveredDaysAgo: 9);

        // Cancelled by the buyer before any offer.
        $order = $this->order(6, '2000', 9, OrderStatus::Dibatalkan);
        $order->forceFill([
            'cancelled_at' => $this->daysAgo(8), 'cancelled_by' => $order->customer->user_id, 'cancel_reason' => 'Kebutuhan berubah.',
        ])->save();

        // An offer expired, a new one is waiting for the buyer.
        $order = $this->order(6, '3000', 5, OrderStatus::Ditawarkan);
        $this->offer($order, '5300', OfferStatus::Expired, sentDaysAgo: 4);
        $this->offer($order, '5250', OfferStatus::Pending, sentDaysAgo: 1);

        // On the road today, down payment received.
        $order = $this->order(4, '14000', 4, OrderStatus::DalamPengiriman, '5250', approvedDaysAgo: 3);
        $this->shipment($order, 2, 2, departedDaysAgo: 0);
        $this->payment($order, '20000000', 2);

        // Scheduled for tomorrow.
        $order = $this->order(1, '7500', 3, OrderStatus::Dijadwalkan, '5200', approvedDaysAgo: 2);
        $this->shipment($order, 1, 1, scheduledInDays: 1);

        // The buyer rejected the offer; the admin can send a new one.
        $order = $this->order(3, '11000', 3, OrderStatus::DitolakPembeli);
        $this->offer($order, '5400', OfferStatus::Rejected, sentDaysAgo: 2, rejectReason: 'Harga terlalu tinggi, mohon Rp 5.000/kg.');

        // Accepted, waiting to be scheduled.
        $this->order(5, '10000', 2, OrderStatus::Disetujui, '5180', approvedDaysAgo: 1);

        // Offer waiting for the buyer.
        $order = $this->order(2, '9000', 2, OrderStatus::Ditawarkan);
        $this->offer($order, '5200', OfferStatus::Pending, sentDaysAgo: 0);

        // Accepted today, waiting to be scheduled.
        $this->order(6, '5000', 1, OrderStatus::Disetujui, '5250', approvedDaysAgo: 0);

        // Waiting for an offer.
        $this->order(4, '4000', 1, OrderStatus::MenungguPenawaran);
        $this->order(5, '15000', 0, OrderStatus::MenungguPenawaran);
    }

    /**
     * An order with consistent columns. With a price it also gets the
     * accepted offer that set that price.
     */
    private function order(int $customer, string $qty, int $createdDaysAgo, OrderStatus $status, ?string $price = null, ?int $approvedDaysAgo = null): Order
    {
        $customer = $this->customers[$customer];
        $createdAt = $this->daysAgo($createdDaysAgo, '08:15');

        $order = new Order([
            'customer_id' => $customer->id,
            'qty_kg' => $qty,
            'destination_regency' => $customer->regency,
            'destination_address' => $customer->address,
            'requested_date' => $createdAt->copy()->addDays(7)->toDateString(),
            'notes' => self::MARKER,
            'created_by' => $customer->user_id,
        ]);
        $order->forceFill(['status' => $status, 'created_at' => $createdAt, 'updated_at' => $createdAt]);

        if ($price !== null) {
            $approvedAt = $this->daysAgo($approvedDaysAgo ?? $createdDaysAgo, '10:00');
            $order->forceFill([
                'agreed_price_per_kg' => $price,
                'total_amount' => bcmul($qty, $price, 2),
                'approved_at' => $approvedAt,
            ]);
        }

        $order->save();

        if ($price !== null) {
            $this->offer($order, $price, OfferStatus::Accepted, sentDaysAgo: $createdDaysAgo, respondedAt: $order->approved_at);
        }

        return $order;
    }

    private function offer(Order $order, string $price, OfferStatus $status, int $sentDaysAgo, ?CarbonInterface $respondedAt = null, ?string $rejectReason = null): PriceOffer
    {
        $sentAt = $this->daysAgo($sentDaysAgo, '09:00');

        $offer = new PriceOffer([
            'order_id' => $order->id,
            'price_per_kg' => $price,
            'total_amount' => bcmul($order->qty_kg, $price, 2),
            'valid_until' => $sentAt->copy()->addDays(Settings::offerValidDays())->toDateString(),
            'admin_note' => self::MARKER,
            'offered_by' => $this->admin->id,
        ]);
        $offer->forceFill([
            'status' => $status,
            'reject_reason' => $rejectReason,
            'responded_at' => match ($status) {
                OfferStatus::Accepted => $respondedAt ?? $sentAt->copy()->addHours(3),
                OfferStatus::Rejected => $sentAt->copy()->addHours(5),
                default => null,
            },
            'created_at' => $sentAt,
            'updated_at' => $sentAt,
        ])->save();

        return $offer;
    }

    /**
     * A shipment and its status log; the stock-out row is written through
     * StockService when the shipment has departed.
     */
    private function shipment(Order $order, int $vehicle, int $driver, ?int $departedDaysAgo = null, ?int $deliveredDaysAgo = null, int $scheduledInDays = 0): Shipment
    {
        $departedAt = $departedDaysAgo === null ? null : $this->daysAgo($departedDaysAgo, '06:30');
        $deliveredAt = $deliveredDaysAgo === null ? null : $this->daysAgo($deliveredDaysAgo, '15:45');
        $scheduledDate = $departedAt?->toDateString() ?? now()->addDays($scheduledInDays)->toDateString();
        $scheduledAt = $order->approved_at->copy()->addHours(2);

        $status = match (true) {
            $deliveredAt !== null => ShipmentStatus::Selesai,
            $departedAt !== null => ShipmentStatus::DalamPengiriman,
            default => ShipmentStatus::Dijadwalkan,
        };

        $shipment = new Shipment([
            'order_id' => $order->id,
            'vehicle_id' => $this->vehicles[$vehicle]->id,
            'driver_id' => $this->drivers[$driver]->id,
            'scheduled_date' => $scheduledDate,
            'notes' => self::MARKER,
            'scheduled_by' => $this->admin->id,
        ]);
        $shipment->forceFill([
            'status' => $status,
            'departed_at' => $departedAt,
            'delivered_at' => $deliveredAt,
            'created_at' => $scheduledAt,
            'updated_at' => $deliveredAt ?? $departedAt ?? $scheduledAt,
        ])->save();

        $this->log($shipment, ShipmentStatus::Dijadwalkan, $scheduledAt);

        if ($departedAt !== null) {
            $this->stock->recordOutForShipment($shipment, $this->admin);
            $this->log($shipment, ShipmentStatus::DalamPengiriman, $departedAt);
        }

        if ($deliveredAt !== null) {
            $this->log($shipment, ShipmentStatus::Selesai, $deliveredAt);
            $order->forceFill(['completed_at' => $deliveredAt])->save();
        }

        return $shipment;
    }

    private function log(Shipment $shipment, ShipmentStatus $status, CarbonInterface $at): void
    {
        ShipmentStatusLog::create([
            'shipment_id' => $shipment->id,
            'status' => $status,
            'changed_by' => $this->admin->id,
            'changed_at' => $at,
            'note' => self::MARKER,
        ]);
    }

    private function payment(Order $order, string $amount, int $daysAgo, bool $withProof = false): void
    {
        $proof = $withProof ? $this->demoProof($order) : null;

        Payment::create([
            'order_id' => $order->id,
            'paid_at' => $this->daysAgo($daysAgo)->toDateString(),
            'amount' => $amount,
            'bank_name' => 'Bank Demo',
            'reference_no' => sprintf('DEMO-%s-%02d', $order->code, $order->payments()->count() + 1),
            'proof_path' => $proof,
            'notes' => self::MARKER,
            'recorded_by' => $this->admin->id,
        ]);
    }

    /**
     * A small generated PNG marked DATA DEMO, stored where PaymentService keeps
     * proofs, so the proof pages (admin and buyer) have something to open.
     */
    private function demoProof(Order $order): string
    {
        $path = "payment-proofs/{$order->id}/demo-bukti-transfer.png";

        if (function_exists('imagecreatetruecolor')) {
            $image = imagecreatetruecolor(320, 160);
            imagefill($image, 0, 0, imagecolorallocate($image, 0xF7, 0xF8, 0xF2));
            $ink = imagecolorallocate($image, 0x11, 0x11, 0x11);
            imagestring($image, 5, 20, 40, 'BUKTI TRANSFER', $ink);
            imagestring($image, 4, 20, 70, $order->code.' - Bank Demo', $ink);
            imagestring($image, 5, 20, 110, self::MARKER, imagecolorallocate($image, 0x2F, 0x6B, 0x3D));
            ob_start();
            imagepng($image);
            $png = (string) ob_get_clean();
            imagedestroy($image);
        } else {
            // 1 × 1 px PNG when GD is not installed.
            $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP89+5dPQAI2gO7mKnUzQAAAABJRU5ErkJggg==');
        }

        Storage::disk(PaymentService::PROOF_DISK)->put($path, $png);

        return $path;
    }

    /** That day at that time, but never in the future. */
    private function daysAgo(int $days, string $time = '07:00'): CarbonInterface
    {
        $at = now()->subDays($days)->setTimeFromTimeString($time);

        return $at->isFuture() ? now() : $at;
    }
}
