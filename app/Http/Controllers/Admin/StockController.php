<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockMovementType;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StockAdjustmentRequest;
use App\Http\Requests\Admin\StockInRequest;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A-03 Persediaan. Every figure comes from StockService; this controller
 * only reads the ledger rows for the table and passes forms through.
 */
class StockController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        // Invalid filters are dropped (with a notice) instead of redirecting a GET page.
        $validator = Validator::make($request->query(), [
            'jenis' => ['nullable', Rule::enum(StockMovementType::class)],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $filters = $validator->valid();

        $movements = StockMovement::query()
            ->with(['recorder:id,name', 'shipment:id,code'])
            ->when($filters['jenis'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['dari'] ?? null, fn ($q, $from) => $q->whereDate('moved_at', '>=', $from))
            ->when($filters['sampai'] ?? null, fn ($q, $to) => $q->whereDate('moved_at', '<=', $to))
            ->orderByDesc('moved_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $lowStockKg = Settings::lowStockKg();

        return view('admin.stock.index', [
            'summary' => $this->stock->summary(),
            'isLow' => $this->stock->isLow($lowStockKg),
            'lowStockKg' => $lowStockKg,
            'movements' => $movements,
            'filters' => $filters,
            'filterInvalid' => $validator->fails(),
            'types' => collect(StockMovementType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(),
        ]);
    }

    /** BB-12. */
    public function storeIn(StockInRequest $request): RedirectResponse
    {
        try {
            $movement = $this->stock->recordIn(
                $request->validated('qty_kg'),
                $request->validated('moved_at'),
                $request->validated('source_note'),
                $request->user(),
            );
        } catch (DomainRuleException $e) {
            throw ValidationException::withMessages(['qty_kg' => $e->getMessage()]);
        }

        return redirect()->route('admin.stock.index')
            ->with('success', 'Stok masuk '.kg($movement->qty_kg).' dicatat.');
    }

    /** Refused (as a validation error) when it would push on hand below allocated. */
    public function storeAdjustment(StockAdjustmentRequest $request): RedirectResponse
    {
        try {
            $movement = $this->stock->recordAdjustment(
                $request->signedQty(),
                $request->validated('adjustment_note'),
                $request->user(),
                $request->validated('adjustment_date'),
            );
        } catch (DomainRuleException $e) {
            throw ValidationException::withMessages(['adjustment_kg' => $e->getMessage()]);
        }

        return redirect()->route('admin.stock.index')
            ->with('success', 'Penyesuaian '.kg($movement->qty_kg).' dicatat.');
    }
}
