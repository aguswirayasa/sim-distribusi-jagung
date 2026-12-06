<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Exceptions\DomainRuleException;
use App\Exceptions\ShipmentRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScheduleShipmentRequest;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Vehicle;
use App\Services\ShipmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A-08 Pengiriman: list, schedule form, detail and reschedule. Status
 * changes go through ShipmentStatusController; every rule is in
 * ShipmentService. Cancelled shipments are left out of the list (they show
 * only on the order's history).
 */
class ShipmentController extends Controller
{
    /** Tab key => label; "aktif" (the default) is every unfinished delivery. */
    public const TABS = [
        'aktif' => 'Aktif',
        'dijadwalkan' => 'Dijadwalkan',
        'dalam_pengiriman' => 'Dalam pengiriman',
        'selesai' => 'Selesai',
        'semua' => 'Semua',
    ];

    public function __construct(private ShipmentService $shipments) {}

    public function index(Request $request): View
    {
        // Invalid filters are dropped (with a notice) instead of redirecting a GET page.
        $validator = Validator::make($request->query(), [
            'status' => ['nullable', Rule::in(array_keys(self::TABS))],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $filters = $validator->valid();
        $tab = $filters['status'] ?? 'aktif';

        $dated = fn (Builder $q) => $q
            ->when($filters['dari'] ?? null, fn ($q, $from) => $q->whereDate('scheduled_date', '>=', $from))
            ->when($filters['sampai'] ?? null, fn ($q, $to) => $q->whereDate('scheduled_date', '<=', $to));

        $counts = collect(self::TABS)->map(fn ($label, $key) => $dated(self::inTab($key))->count());

        $shipments = $dated(self::inTab($tab))
            ->with(['order:id,code,customer_id,qty_kg,destination_regency', 'order.customer:id,name,business_name', 'vehicle:id,plate_number', 'driver:id,name'])
            ->orderByRaw('case status when ? then 0 when ? then 1 else 2 end', [ShipmentStatus::DalamPengiriman->value, ShipmentStatus::Dijadwalkan->value])
            ->orderBy($tab === 'selesai' ? 'delivered_at' : 'scheduled_date', $tab === 'selesai' ? 'desc' : 'asc')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.shipments.index', [
            'shipments' => $shipments,
            'tab' => $tab,
            'counts' => $counts,
            'filters' => $filters,
            'filterInvalid' => $validator->fails(),
            'toSchedule' => Order::inStatus(OrderStatus::Disetujui)->with('customer:id,name,business_name')->orderBy('approved_at')->get(),
        ]);
    }

    /** The form, opened from the order page: /admin/pengiriman/jadwalkan?order={id}. */
    public function create(Request $request): View|RedirectResponse
    {
        $order = Order::with('customer')->find($request->integer('order'));

        if ($order === null) {
            return redirect()->route('admin.shipments.index')->with('error', 'Pilih pesanan yang akan dijadwalkan dari daftar "Siap dijadwalkan".');
        }

        if ($order->status !== OrderStatus::Disetujui) {
            return redirect()->route('admin.orders.show', $order)->with('error', "Pesanan {$order->code} tidak dapat dijadwalkan: statusnya \"{$order->status->label()}\".");
        }

        return $this->form($order);
    }

    public function store(ScheduleShipmentRequest $request): RedirectResponse
    {
        $order = Order::findOrFail($request->validated('order_id'));

        try {
            $shipment = $this->shipments->schedule(
                $order,
                Vehicle::findOrFail($request->validated('vehicle_id')),
                Driver::findOrFail($request->validated('driver_id')),
                $request->validated('scheduled_date'),
                $request->user(),
                $request->validated('notes'),
            );
        } catch (ShipmentRuleException $e) {
            throw ValidationException::withMessages([$e->field ?? 'vehicle_id' => $e->getMessage()]);
        } catch (DomainRuleException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.shipments.show', $shipment)->with('success', sprintf(
            'Pesanan %s dijadwalkan sebagai %s, kirim %s.',
            $order->code,
            $shipment->code,
            tanggal($shipment->scheduled_date),
        ));
    }

    public function show(Shipment $shipment): View
    {
        $shipment->load([
            'order.customer',
            'vehicle',
            'driver',
            'scheduler:id,name',
            'statusLogs.changedBy:id,name',
            'stockMovement',
        ]);

        $replacement = $shipment->isCancelled()
            ? Shipment::where('order_id', $shipment->order_id)->where('id', '>', $shipment->id)->orderBy('id')->first(['id', 'code'])
            : null;

        return view('admin.shipments.show', ['shipment' => $shipment, 'replacement' => $replacement]);
    }

    /** Reschedule form: another vehicle, driver or date before departure. */
    public function edit(Shipment $shipment): View|RedirectResponse
    {
        if (! $this->isReschedulable($shipment)) {
            return redirect()->route('admin.shipments.show', $shipment)->with('error', "Jadwal pengiriman {$shipment->code} tidak dapat diubah lagi.");
        }

        return $this->form($shipment->order()->with('customer')->firstOrFail(), $shipment);
    }

    public function update(ScheduleShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        try {
            $new = $this->shipments->reschedule(
                $shipment,
                Vehicle::findOrFail($request->validated('vehicle_id')),
                Driver::findOrFail($request->validated('driver_id')),
                $request->validated('scheduled_date'),
                $request->user(),
                $request->validated('notes'),
            );
        } catch (ShipmentRuleException $e) {
            throw ValidationException::withMessages([$e->field ?? 'vehicle_id' => $e->getMessage()]);
        } catch (DomainRuleException $e) {
            return redirect()->route('admin.shipments.show', $shipment)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.shipments.show', $new)->with('success', sprintf(
            'Jadwal diubah: %s menggantikan %s, kirim %s.',
            $new->code,
            $shipment->code,
            tanggal($new->scheduled_date),
        ));
    }

    private function form(Order $order, ?Shipment $shipment = null): View
    {
        // R4: only vehicles and drivers that are free. A reschedule may keep its own.
        $vehicles = Vehicle::query()
            ->where(fn ($q) => $q->available()->when($shipment, fn ($q) => $q->orWhere('id', $shipment->vehicle_id)))
            ->orderBy('capacity_kg')->orderBy('plate_number')
            ->get();
        $drivers = Driver::query()
            ->where(fn ($q) => $q->available()->when($shipment, fn ($q) => $q->orWhere('id', $shipment->driver_id)))
            ->orderBy('name')
            ->get();

        $requested = $order->requested_date;
        $defaultDate = $shipment?->scheduled_date->max(today()) ?? ($requested && $requested->gte(today()) ? $requested : today());

        return view('admin.shipments.create', [
            'order' => $order,
            'shipment' => $shipment,
            'vehicles' => $vehicles,
            'drivers' => $drivers,
            'fits' => $vehicles->filter(fn (Vehicle $v) => bccomp((string) $order->qty_kg, (string) $v->capacity_kg, 2) <= 0),
            'defaultDate' => $defaultDate->toDateString(),
        ]);
    }

    private function isReschedulable(Shipment $shipment): bool
    {
        return ! $shipment->isCancelled() && $shipment->status === ShipmentStatus::Dijadwalkan;
    }

    /** @return Builder<Shipment> */
    private static function inTab(string $tab): Builder
    {
        // Cancelled shipments never appear here; active() already leaves them out.
        return match ($tab) {
            'aktif' => Shipment::active(),
            'dijadwalkan', 'dalam_pengiriman' => Shipment::active()->where('status', $tab),
            'selesai' => Shipment::where('status', ShipmentStatus::Selesai)->whereNull('cancelled_at'),
            default => Shipment::whereNull('cancelled_at'),
        };
    }
}
