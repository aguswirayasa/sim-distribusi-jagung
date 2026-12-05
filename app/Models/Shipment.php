<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use App\Models\Concerns\HasCode;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** `status`, `code` and the timestamps change only through ShipmentService. */
#[Fillable(['order_id', 'vehicle_id', 'driver_id', 'scheduled_date', 'notes', 'scheduled_by'])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasCode, HasFactory;

    public const CODE_PREFIX = 'KRM';

    protected $attributes = [
        'status' => 'dijadwalkan',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'scheduled_date' => 'date',
            'departed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<User, $this> */
    public function scheduler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_by');
    }

    /** Oldest first, for the timeline. @return HasMany<ShipmentStatusLog, $this> */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(ShipmentStatusLog::class)->orderBy('changed_at')->orderBy('id');
    }

    /** @return HasOne<StockMovement, $this> */
    public function stockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class);
    }

    /**
     * Unfinished deliveries that still hold their vehicle and driver (R4):
     * not Selesai and not cancelled.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', ShipmentStatus::Selesai)->whereNull('cancelled_at');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }
}
