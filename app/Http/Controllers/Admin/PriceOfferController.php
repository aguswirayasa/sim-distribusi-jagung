<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PriceOfferRequest;
use App\Models\Order;
use App\Services\OrderWorkflow;
use Illuminate\Http\RedirectResponse;

/** A-05 Kirim penawaran harga (BB-08). The rules (R2) live in OrderWorkflow::sendOffer(). */
class PriceOfferController extends Controller
{
    public function store(PriceOfferRequest $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        try {
            $offer = $workflow->sendOffer(
                $order,
                $request->validated('price_per_kg'),
                $request->user(),
                $request->validated('valid_until'),
                $request->validated('admin_note'),
            );
        } catch (DomainRuleException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.orders.show', $order)->with('success', sprintf(
            'Penawaran %s/kg (total %s) dikirim ke pembeli. Berlaku hingga %s.',
            rupiah($offer->price_per_kg),
            rupiah($offer->total_amount),
            tanggal($offer->valid_until),
        ));
    }
}
