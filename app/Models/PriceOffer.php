<?php

namespace App\Models;

use App\Enums\OfferStatus;
use Database\Factories\PriceOfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** `status`, `responded_at` and `reject_reason` change only through OrderWorkflow. */
#[Fillable(['order_id', 'price_per_kg', 'total_amount', 'valid_until', 'admin_note', 'offered_by'])]
class PriceOffer extends Model
{
    /** @use HasFactory<PriceOfferFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'price_per_kg' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'valid_until' => 'date',
            'responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function offeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', OfferStatus::Pending);
    }

    /**
     * Open offers whose last valid day has passed (Q4: valid through `valid_until`).
     *
     * @param  Builder<self>  $query
     */
    public function scopeExpiredBy(Builder $query, ?\DateTimeInterface $now = null): void
    {
        $query->where('status', OfferStatus::Pending)
            ->whereDate('valid_until', '<', ($now ?? now())->format('Y-m-d'));
    }

    /** True once the last valid day has passed, even before expireOffers() has run. */
    public function isPastValidity(?\DateTimeInterface $now = null): bool
    {
        return $this->valid_until->format('Y-m-d') < ($now ?? now())->format('Y-m-d');
    }
}
