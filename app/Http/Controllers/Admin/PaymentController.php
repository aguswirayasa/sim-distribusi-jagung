<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A-09 Pembayaran: outstanding balances by customer and order, payment
 * history, record (modal) and delete. Every figure and rule is in
 * PaymentService; paid, balance and status are computed.
 */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(): View
    {
        $receivables = PaymentService::receivables()
            ->with('customer:id,name,business_name,phone')
            ->orderBy('orders.approved_at')
            ->get();

        $byCustomer = $receivables
            ->groupBy('customer_id')
            ->map(fn ($orders) => [
                'customer' => $orders->first()->customer,
                'orders' => $orders,
                'balance' => $orders->reduce(fn (string $sum, Order $o) => bcadd($sum, $this->payments->balance($o), 2), '0.00'),
            ])
            ->sortByDesc(fn ($group) => (float) $group['balance'])
            ->values();

        return view('admin.payments.index', [
            'groups' => $byCustomer,
            'outstanding' => $byCustomer->reduce(fn (string $sum, array $g) => bcadd($sum, $g['balance'], 2), '0.00'),
            'orderCount' => $receivables->count(),
            'history' => Payment::query()
                ->with(['order:id,code,customer_id', 'order.customer:id,name,business_name', 'recorder:id,name'])
                ->latest('paid_at')->latest('id')
                ->paginate(15),
        ]);
    }

    public function store(RecordPaymentRequest $request): RedirectResponse
    {
        $order = Order::findOrFail($request->validated('order_id'));

        try {
            $payment = $this->payments->record(
                $order,
                $request->amount(),
                $request->validated('paid_at'),
                $request->validated('bank_name'),
                $request->validated('reference_no'),
                $request->user(),
                $request->file('proof'),
                $request->validated('payment_notes'),
            );
        } catch (DomainRuleException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        $balance = $this->payments->balance($order);

        return back()->with('success', sprintf(
            'Pembayaran %s untuk %s dicatat. %s',
            rupiah($payment->amount),
            $order->code,
            bccomp($balance, '0', 2) > 0 ? 'Sisa tagihan '.rupiah($balance).'.' : 'Pesanan sudah lunas.',
        ));
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        try {
            $this->payments->delete($payment, request()->user());
        } catch (DomainRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', sprintf('Pembayaran %s tanggal %s dihapus.', rupiah($payment->amount), tanggal($payment->paid_at)));
    }

    /** The proof image or PDF, from the private disk. */
    public function proof(Payment $payment): StreamedResponse
    {
        Gate::authorize('viewProof', $payment);

        return self::proofResponse($payment);
    }

    public static function proofResponse(Payment $payment): StreamedResponse
    {
        $disk = Storage::disk(PaymentService::PROOF_DISK);

        abort_if($payment->proof_path === null || ! $disk->exists($payment->proof_path), 404);

        $name = 'bukti-'.$payment->order()->value('code').'-'.$payment->id.'.'.pathinfo($payment->proof_path, PATHINFO_EXTENSION);

        return $disk->response($payment->proof_path, $name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
