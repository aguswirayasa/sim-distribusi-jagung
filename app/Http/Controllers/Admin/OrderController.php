<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelOrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Services\OrderWorkflow;
use App\Services\StockService;
use App\Support\Navigation\OrdersAwaitingOffer;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A-04 Pesanan: list, detail and cancel. Offers go through PriceOfferController. */
class OrderController extends Controller
{
    /** The pseudo-status filter for orders that can receive an offer now. */
    public const AWAITING_OFFER = 'perlu-penawaran';

    public function __construct(private OrderWorkflow $workflow) {}

    public function index(Request $request): View
    {
        // Invalid filters are dropped (with a notice) instead of redirecting a GET page.
        $validator = Validator::make($request->query(), [
            'status' => ['nullable', Rule::in([self::AWAITING_OFFER, ...OrderStatus::values()])],
            'kabupaten' => ['nullable', 'string', 'max:100'],
            'pelanggan' => ['nullable', 'integer', 'exists:customers,id'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $filters = $validator->valid();
        $status = $filters['status'] ?? null;

        $orders = Order::query()
            ->with('customer:id,name,business_name')
            ->when($status === self::AWAITING_OFFER, fn ($q) => $q->inStatus(OrdersAwaitingOffer::statuses()))
            ->when($status && $status !== self::AWAITING_OFFER, fn ($q) => $q->where('status', $status))
            ->when($filters['kabupaten'] ?? null, fn ($q, $regency) => $q->where('destination_regency', $regency))
            ->when($filters['pelanggan'] ?? null, fn ($q, $customer) => $q->where('customer_id', $customer))
            ->when($filters['dari'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['sampai'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $regencies = Settings::regencies();
        foreach (Order::query()->distinct()->orderBy('destination_regency')->pluck('destination_regency') as $used) {
            in_array($used, $regencies, true) || $regencies[] = $used;
        }

        return view('admin.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'filterInvalid' => $validator->fails(),
            'awaitingOffer' => Order::inStatus(OrdersAwaitingOffer::statuses())->count(),
            'statuses' => collect(OrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
            'regencies' => array_combine($regencies, $regencies),
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'business_name'])
                ->mapWithKeys(fn (Customer $c) => [$c->id => $c->displayName()])->all(),
        ]);
    }

    public function show(Order $order, StockService $stock): View
    {
        $order->load(['customer', 'creator:id,name,role', 'canceller:id,name,role', 'offers.offeredBy:id,name', 'openOffer', 'shipment']);

        return view('admin.orders.show', [
            'order' => $order,
            'available' => $stock->available(),
            'defaultValidUntil' => today()->addDays(Settings::offerValidDays())->toDateString(),
        ]);
    }

    /** A-04: reject or cancel before dispatch (R6). A refused move is flashed, never a 500. */
    public function cancel(CancelOrderRequest $request, Order $order): RedirectResponse
    {
        try {
            $this->workflow->cancelByAdmin($order, $request->user(), $request->validated('cancel_reason'));
        } catch (DomainRuleException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', "Pesanan {$order->code} dibatalkan.");
    }
}
