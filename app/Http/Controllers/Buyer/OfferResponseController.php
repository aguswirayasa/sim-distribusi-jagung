<?php

namespace App\Http\Controllers\Buyer;

use App\Exceptions\DomainRuleException;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\RejectOfferRequest;
use App\Models\PriceOffer;
use App\Services\OrderWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * B-05: the buyer accepts or rejects the open offer on their own order
 * (OrderPolicy@respond). The rules (R3: lock, re-check, stock) live in
 * OrderWorkflow; a refusal comes back as an `error` flash.
 */
class OfferResponseController extends Controller
{
    public function __construct(private OrderWorkflow $workflow) {}

    public function accept(Request $request, PriceOffer $offer): RedirectResponse
    {
        $order = $offer->order;
        Gate::authorize('respond', $order);

        try {
            $this->workflow->accept($offer, $request->user());
        } catch (InsufficientStockException $e) {
            return redirect()->route('buyer.orders.show', $order)->with('error',
                'Maaf, penawaran belum dapat disetujui. '.$e->getMessage().' Admin sudah diberi tahu dan akan menghubungi Anda.');
        } catch (DomainRuleException $e) {
            return redirect()->route('buyer.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('buyer.orders.show', $order)
            ->with('success', "Penawaran disetujui. Stok untuk pesanan {$order->code} sudah disiapkan; admin akan menjadwalkan pengiriman.");
    }

    public function reject(RejectOfferRequest $request, PriceOffer $offer): RedirectResponse
    {
        $order = $offer->order;
        Gate::authorize('respond', $order);

        try {
            $this->workflow->reject($offer, $request->user(), $request->validated('reject_reason'));
        } catch (DomainRuleException $e) {
            return redirect()->route('buyer.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('buyer.orders.show', $order)
            ->with('success', 'Penawaran ditolak. Admin dapat mengirim penawaran baru.');
    }
}
