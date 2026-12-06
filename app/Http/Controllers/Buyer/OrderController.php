<?php

namespace App\Http\Controllers\Buyer;

use App\Enums\OrderStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\OrderRequest;
use App\Http\Requests\CancelOrderRequest;
use App\Models\Order;
use App\Services\OrderWorkflow;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * B-03 Buat pesanan, B-04 Pesanan saya, B-09 cancel. Every query is scoped
 * to the signed-in buyer's customer; OrderPolicy guards single orders.
 */
class OrderController extends Controller
{
    /**
     * B-04 status tabs: key => [label, statuses]. "semua" shows everything.
     *
     * @var array<string, array{0: string, 1: list<OrderStatus>}>
     */
    public const TABS = [
        'menunggu' => ['Menunggu penawaran', [OrderStatus::MenungguPenawaran]],
        'perlu-respons' => ['Perlu respons', [OrderStatus::Ditawarkan]],
        'diproses' => ['Diproses', [OrderStatus::Disetujui, OrderStatus::Dijadwalkan]],
        'dikirim' => ['Dikirim', [OrderStatus::DalamPengiriman]],
        'selesai' => ['Selesai', [OrderStatus::Selesai]],
        'batal' => ['Ditolak/Batal', [OrderStatus::DitolakPembeli, OrderStatus::Dibatalkan]],
    ];

    public function __construct(private OrderWorkflow $workflow) {}

    public function index(Request $request): View
    {
        $customer = $request->user()->customer;
        $tab = array_key_exists((string) $request->query('status'), self::TABS) ? $request->query('status') : 'semua';

        $counts = Order::forCustomer($customer)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $tabs = ['semua' => ['label' => 'Semua', 'count' => (int) $counts->sum()]];
        foreach (self::TABS as $key => [$label, $statuses]) {
            $tabs[$key] = [
                'label' => $label,
                'count' => (int) collect($statuses)->sum(fn (OrderStatus $s) => $counts[$s->value] ?? 0),
            ];
        }

        $orders = Order::forCustomer($customer)
            ->when($tab !== 'semua', fn ($q) => $q->inStatus(self::TABS[$tab][1]))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('buyer.orders.index', compact('orders', 'tabs', 'tab'));
    }

    public function create(Request $request): View
    {
        return view('buyer.orders.create', [
            'customer' => $request->user()->customer,
            'regencies' => Settings::regencies(),
        ]);
    }

    public function store(OrderRequest $request): RedirectResponse
    {
        $customer = $request->user()->customer;

        if ($customer === null) {
            return redirect()->route('profile.edit')
                ->with('warning', 'Lengkapi profil Anda (telepon, kabupaten, alamat) sebelum membuat pesanan.');
        }

        $order = $this->workflow->submit($customer, $request->validated(), $request->user());

        return redirect()->route('buyer.orders.show', $order)
            ->with('success', "Pesanan {$order->code} terkirim. Admin akan mengirim penawaran harga.");
    }

    public function show(Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load(['openOffer', 'latestOffer', 'shipment', 'canceller:id,name,role']);

        return view('buyer.orders.show', ['order' => $order]);
    }

    public function cancel(CancelOrderRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('cancel', $order);

        try {
            $this->workflow->cancelByBuyer($order, $request->user(), $request->validated('cancel_reason'));
        } catch (DomainRuleException $e) {
            return redirect()->route('buyer.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('buyer.orders.show', $order)->with('success', "Pesanan {$order->code} dibatalkan.");
    }
}
