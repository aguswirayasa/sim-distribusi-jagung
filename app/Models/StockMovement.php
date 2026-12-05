<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stock ledger row. Write these through StockService only, which enforces
 * the adjustment guard and the one-out-per-shipment rule.
 */
#[Fillable(['type', 'qty_kg', 'moved_at', 'source_note', 'shipment_id', 'recorded_by'])]
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'qty_kg' => 'decimal:2',
            'moved_at' => 'date',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeOfType(Builder $query, StockMovementType $type): void
    {
        $query->where('type', $type);
    }

    /** Effect on on-hand stock: negative for `out`, signed for adjustments. */
    public function signedQty(): string
    {
        return $this->type === StockMovementType::Out
            ? bcmul($this->qty_kg, '-1', 2)
            : $this->qty_kg;
    }
}
