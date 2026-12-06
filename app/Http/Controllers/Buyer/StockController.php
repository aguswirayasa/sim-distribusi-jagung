<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * B-02 Stok tersedia. Available kg from StockService and when it last
 * changed. Never shows a price: prices only come with an offer (A-05).
 */
class StockController extends Controller
{
    public function __invoke(StockService $stock): View
    {
        return view('buyer.stock.index', [
            'available' => $stock->available(),
            // Nothing left to order: available is below 0,01 kg.
            'soldOut' => $stock->isLow('0.01'),
            'updatedAt' => $this->lastChange(),
        ]);
    }

    /** The latest ledger row or allocation change (accepted or cancelled order), whichever is newer. */
    private function lastChange(): ?Carbon
    {
        $times = array_filter([
            StockMovement::max('created_at'),
            Order::max('approved_at'),
            Order::max('cancelled_at'),
        ]);

        return $times === [] ? null : Carbon::parse(max($times));
    }
}
