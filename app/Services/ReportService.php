<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Support\Navigation\OrdersAwaitingOffer;
use App\Support\ReportPeriod;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reports (A-10, A-11) and the two dashboards (A-01, buyer). Read-only.
 *
 * The report page, its PDF and its Excel file all render the array from
 * one report() call, so the three always show the same numbers (BB-22).
 *
 * Where each figure comes from (contracts from PR #6):
 *   - Pesanan: orders submitted in the period (created_at), by status.
 *     Deal value counts only statuses with a deal price, so an order
 *     cancelled after acceptance adds nothing.
 *   - Distribusi: the stock-out ledger rows (R5, one per dispatched
 *     shipment) dated in the period by moved_at, which is the departure
 *     day; joined to shipment → order for the breakdowns. Cancelled
 *     shipments never count.
 *   - Pengiriman: shipments that are not cancelled and that departed in
 *     the period, or have not departed and are scheduled in it.
 *   - Pembayaran: payments by paid_at (cash received). Receivables come
 *     from PaymentService::receivables() / outstandingTotal() and are the
 *     balance as of today, not of the period.
 *
 * Every breakdown is folded from the same detail rows with bcmath, so a
 * total always equals the sum of its rows (BB-21) and grouping by month
 * needs no driver-specific SQL. kg and rupiah are 2-decimal strings.
 */
class ReportService
{
    private const SCALE = 2;

    public function __construct(
        private StockService $stock,
        private PaymentService $payments,
    ) {}

    /**
     * Everything the report page, PDF and Excel show for one period.
     *
     * @return array{period: ReportPeriod, generated_at: CarbonImmutable, orders: array, distribution: array, deliveries: array, payments: array}
     */
    public function report(ReportPeriod $period): array
    {
        return [
            'period' => $period,
            'generated_at' => CarbonImmutable::now(),
            'orders' => $this->orders($period),
            'distribution' => $this->distribution($period),
            'deliveries' => $this->deliveries($period),
            'payments' => $this->payments($period),
        ];
    }

    /**
     * Orders submitted in the period, by status (every status, zeros included).
     *
     * @return array{rows: list<array>, by_status: list<array>, totals: array{count: int, qty_kg: string, value: string}}
     */
    public function orders(ReportPeriod $period): array
    {
        $rows = Order::query()
            ->with('customer:id,name,business_name')
            ->where('created_at', '>=', $period->startsAt())
            ->where('created_at', '<', $period->endsBefore())
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->map(fn (Order $order) => [
                'date' => $order->created_at,
                'code' => $order->code,
                'customer' => $order->customer->displayName(),
                'regency' => $order->destination_regency,
                'qty_kg' => self::dec($order->qty_kg),
                'status' => $order->status,
                // Only a live deal counts; null for no price yet or cancelled.
                'value' => $order->status->hasDealPrice() ? self::dec($order->total_amount) : null,
            ]);

        $byStatus = collect(OrderStatus::cases())->map(function (OrderStatus $status) use ($rows) {
            $group = $rows->where('status', $status);

            return [
                'status' => $status,
                'count' => $group->count(),
                'qty_kg' => self::sum($group, 'qty_kg'),
                'value' => $status->hasDealPrice() ? self::sum($group, 'value') : null,
            ];
        });

        return [
            'rows' => $rows->values()->all(),
            'by_status' => $byStatus->values()->all(),
            'totals' => [
                'count' => $rows->count(),
                'qty_kg' => self::sum($rows, 'qty_kg'),
                'value' => self::sum($rows, 'value'),
            ],
        ];
    }

    /**
     * kg that left the warehouse in the period: total, by month, by
     * regency, by customer and by vehicle, plus one row per shipment.
     *
     * @return array{rows: list<array>, by_month: list<array>, by_regency: list<array>, by_customer: list<array>, by_vehicle: list<array>, totals: array{count: int, qty_kg: string, value: string}}
     */
    public function distribution(ReportPeriod $period): array
    {
        $rows = $this->outMovements($period)
            ->with(['shipment.order.customer:id,name,business_name', 'shipment.vehicle:id,plate_number,type', 'shipment.driver:id,name'])
            ->orderBy('moved_at')->orderBy('id')
            ->get()
            ->map(function (StockMovement $out) {
                $shipment = $out->shipment;
                $order = $shipment->order;

                return [
                    'date' => $out->moved_at,
                    'month' => $out->moved_at->format('Y-m'),
                    'shipment_code' => $shipment->code,
                    'order_code' => $order->code,
                    'customer_id' => $order->customer_id,
                    'customer' => $order->customer->displayName(),
                    'regency' => $order->destination_regency,
                    'vehicle_id' => $shipment->vehicle_id,
                    'vehicle' => $shipment->vehicle->plate_number,
                    'driver' => $shipment->driver->name,
                    'qty_kg' => self::dec($out->qty_kg),
                    'value' => self::dec($order->total_amount),
                ];
            });

        $group = fn (string $key, string $label) => $rows
            ->groupBy($key)
            ->map(fn (Collection $g) => [
                'label' => $g->first()[$label],
                'count' => $g->count(),
                'qty_kg' => self::sum($g, 'qty_kg'),
            ])
            ->sort(fn ($a, $b) => bccomp($b['qty_kg'], $a['qty_kg'], self::SCALE) ?: strcmp($a['label'], $b['label']))
            ->values()
            ->all();

        $byMonth = collect($period->months())->map(fn (string $month) => [
            'month' => $month,
            'label' => ReportPeriod::monthLabel($month),
            'count' => $rows->where('month', $month)->count(),
            'qty_kg' => self::sum($rows->where('month', $month), 'qty_kg'),
        ]);

        return [
            'rows' => $rows->values()->all(),
            'by_month' => $byMonth->all(),
            'by_regency' => $group('regency', 'regency'),
            'by_customer' => $group('customer_id', 'customer'),
            'by_vehicle' => $group('vehicle_id', 'vehicle'),
            'totals' => [
                'count' => $rows->count(),
                'qty_kg' => self::sum($rows, 'qty_kg'),
                'value' => self::sum($rows, 'value'),
            ],
        ];
    }

    /**
     * Delivery status counts for the period (cancelled shipments left out).
     *
     * @return array{rows: list<array>, by_status: list<array>, totals: array{count: int}}
     */
    public function deliveries(ReportPeriod $period): array
    {
        $rows = Shipment::query()
            ->whereNull('cancelled_at')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('departed_at', '>=', $period->startsAt())->where('departed_at', '<', $period->endsBefore()))
                ->orWhere(fn (Builder $q) => $q->whereNull('departed_at')
                    ->whereDate('scheduled_date', '>=', $period->from->toDateString())
                    ->whereDate('scheduled_date', '<=', $period->to->toDateString())))
            ->with(['order:id,code,customer_id,qty_kg,destination_regency', 'order.customer:id,name,business_name', 'vehicle:id,plate_number', 'driver:id,name'])
            ->orderBy('scheduled_date')->orderBy('id')
            ->get()
            ->map(fn (Shipment $s) => [
                'code' => $s->code,
                'order_code' => $s->order->code,
                'customer' => $s->order->customer->displayName(),
                'regency' => $s->order->destination_regency,
                'vehicle' => $s->vehicle->plate_number,
                'driver' => $s->driver->name,
                'qty_kg' => self::dec($s->order->qty_kg),
                'scheduled_date' => $s->scheduled_date,
                'departed_at' => $s->departed_at,
                'delivered_at' => $s->delivered_at,
                'status' => $s->status,
            ]);

        return [
            'rows' => $rows->values()->all(),
            'by_status' => collect(ShipmentStatus::cases())->map(fn (ShipmentStatus $status) => [
                'status' => $status,
                'count' => $rows->where('status', $status)->count(),
            ])->all(),
            'totals' => ['count' => $rows->count()],
        ];
    }

    /**
     * Cash received in the period, and today's receivables.
     *
     * @return array{rows: list<array>, by_customer: list<array>, totals: array{count: int, amount: string}, receivables: list<array>, outstanding: string, as_of: CarbonImmutable}
     */
    public function payments(ReportPeriod $period): array
    {
        $rows = Payment::query()
            ->with(['order:id,code,customer_id', 'order.customer:id,name,business_name'])
            ->whereDate('paid_at', '>=', $period->from->toDateString())
            ->whereDate('paid_at', '<=', $period->to->toDateString())
            ->orderBy('paid_at')->orderBy('id')
            ->get()
            ->map(fn (Payment $p) => [
                'date' => $p->paid_at,
                'order_code' => $p->order->code,
                'customer_id' => $p->order->customer_id,
                'customer' => $p->order->customer->displayName(),
                'bank' => $p->bank_name,
                'reference' => $p->reference_no,
                'amount' => self::dec($p->amount),
            ]);

        $receivables = PaymentService::receivables()
            ->with('customer:id,name,business_name')
            ->orderBy('orders.approved_at')->orderBy('orders.id')
            ->get()
            ->map(fn (Order $order) => [
                'code' => $order->code,
                'customer' => $order->customer->displayName(),
                'status' => $order->status,
                'payment_status' => $this->payments->status($order),
                'total' => self::dec($order->total_amount),
                'paid' => $this->payments->paid($order),
                'balance' => $this->payments->balance($order),
            ]);

        return [
            'rows' => $rows->values()->all(),
            'by_customer' => $rows->groupBy('customer_id')
                ->map(fn (Collection $g) => ['label' => $g->first()['customer'], 'count' => $g->count(), 'amount' => self::sum($g, 'amount')])
                ->sort(fn ($a, $b) => bccomp($b['amount'], $a['amount'], self::SCALE) ?: strcmp($a['label'], $b['label']))
                ->values()->all(),
            'totals' => ['count' => $rows->count(), 'amount' => self::sum($rows, 'amount')],
            'receivables' => $receivables->values()->all(),
            'outstanding' => $this->payments->outstandingTotal(),
            'as_of' => CarbonImmutable::now(),
        ];
    }

    /**
     * kg distributed per month for the last $months months, this month
     * included, zeros for months without shipments (dashboard chart).
     *
     * @return list<array{month: string, label: string, qty_kg: string}>
     */
    public function monthlyDistribution(int $months = 6): array
    {
        $today = CarbonImmutable::instance(today());
        $period = ReportPeriod::between(
            $today->startOfMonth()->subMonthsNoOverflow($months - 1),
            $today->endOfMonth(),
        );

        $perDay = $this->outMovements($period)
            ->toBase()
            ->selectRaw('moved_at, sum(qty_kg) as qty')
            ->groupBy('moved_at')
            ->get();

        $perMonth = [];
        foreach ($perDay as $day) {
            $month = Carbon::parse($day->moved_at)->format('Y-m');
            $perMonth[$month] = bcadd($perMonth[$month] ?? '0', self::dec($day->qty), self::SCALE);
        }

        return array_map(fn (string $month) => [
            'month' => $month,
            'label' => ReportPeriod::monthLabel($month),
            'qty_kg' => $perMonth[$month] ?? '0.00',
        ], $period->months());
    }

    /**
     * A-01: the admin dashboard (DESIGN §4 order).
     *
     * @return array<string, mixed>
     */
    public function adminDashboard(): array
    {
        $today = CarbonImmutable::instance(today());
        $monthly = $this->monthlyDistribution(6);
        $week = [$today->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $today->endOfWeek(CarbonImmutable::SUNDAY)->toDateString()];

        return [
            'stock' => $this->stock->summary(),
            'stock_low' => $this->stock->isLow(Settings::lowStockKg()),
            'awaiting_offer' => Order::inStatus(OrdersAwaitingOffer::statuses())->count(),
            'awaiting_reply' => Order::inStatus(OrderStatus::Ditawarkan)->count(),
            'to_schedule' => Order::inStatus(OrderStatus::Disetujui)->count(),
            'deliveries_today' => Shipment::active()->whereDate('scheduled_date', $today->toDateString())->count(),
            'deliveries_week' => Shipment::active()
                ->whereDate('scheduled_date', '>=', $week[0])
                ->whereDate('scheduled_date', '<=', $week[1])
                ->count(),
            'week' => $week,
            'outstanding' => $this->payments->outstandingTotal(),
            'receivable_count' => PaymentService::receivables()->count(),
            'monthly' => $monthly,
            'monthly_total' => array_reduce($monthly, fn (string $sum, array $m) => bcadd($sum, $m['qty_kg'], self::SCALE), '0.00'),
            'latest_orders' => PaymentService::withPaid(Order::query())
                ->with('customer:id,name,business_name')
                ->latest('id')
                ->limit(6)
                ->get(),
        ];
    }

    /**
     * The buyer dashboard, scoped to one customer. A buyer without a
     * customer row owns nothing, so every list is empty.
     *
     * @return array<string, mixed>
     */
    public function buyerDashboard(?Customer $customer): array
    {
        $orders = fn () => Order::forCustomer($customer);

        return [
            'offers' => $orders()
                ->inStatus(OrderStatus::Ditawarkan)
                ->whereHas('openOffer')
                ->with('openOffer')
                ->get()
                ->sortBy(fn (Order $o) => $o->openOffer->valid_until)
                ->values(),
            'deliveries' => Shipment::active()
                ->whereHas('order', fn (Builder $q) => $q->forCustomer($customer))
                ->with(['order:id,code,customer_id,qty_kg,destination_regency', 'vehicle', 'driver', 'statusLogs'])
                ->orderBy('scheduled_date')->orderBy('id')
                ->get(),
            'receivables' => PaymentService::receivables()
                ->where('orders.customer_id', $customer?->id ?? 0)
                ->orderBy('orders.approved_at')
                ->get(),
            'outstanding' => $customer ? $this->payments->outstandingTotal($customer) : '0.00',
            'bank_accounts' => Settings::bankAccounts(),
            'in_progress' => $orders()->inStatus([OrderStatus::MenungguPenawaran, OrderStatus::Disetujui])->count(),
        ];
    }

    /**
     * Stock-out rows dated in the period, for shipments that are not
     * cancelled (a dispatched shipment cannot be cancelled today; this
     * keeps it that way in the reports if that ever changes).
     *
     * @return Builder<StockMovement>
     */
    private function outMovements(ReportPeriod $period): Builder
    {
        return StockMovement::query()
            ->where('stock_movements.type', StockMovementType::Out)
            ->whereDate('stock_movements.moved_at', '>=', $period->from->toDateString())
            ->whereDate('stock_movements.moved_at', '<=', $period->to->toDateString())
            ->whereHas('shipment', fn (Builder $q) => $q->whereNull('cancelled_at'));
    }

    /** Σ of a decimal column over rows; null values are skipped. */
    private static function sum(Collection $rows, string $key): string
    {
        return $rows->reduce(fn (string $carry, array $row) => $row[$key] === null ? $carry : bcadd($carry, $row[$key], self::SCALE), '0.00');
    }

    /** MySQL returns DECIMAL as a string; SQLite may return a float or int. */
    private static function dec(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }

        if (is_float($value)) {
            return number_format($value, self::SCALE, '.', '');
        }

        return bcadd((string) $value, '0', self::SCALE);
    }
}
