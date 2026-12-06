<?php

namespace App\Models;

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Models\Concerns\HasCode;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * `status`, `code`, the deal price and the life-cycle timestamps are not
 * fillable: they change only through OrderWorkflow / ShipmentService
 * (with forceFill), never from request input.
 */
#[Fillable(['customer_id', 'qty_kg', 'destination_regency', 'destination_address', 'requested_date', 'notes', 'created_by'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasCode, HasFactory;

    public const CODE_PREFIX = 'ORD';

    protected $attributes = [
        'status' => 'menunggu_penawaran',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'qty_kg' => 'decimal:2',
            'agreed_price_per_kg' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'requested_date' => 'date',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Every offer ever sent, newest first. @return HasMany<PriceOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(PriceOffer::class)->latest('id');
    }

    /** The one pending offer, if any (R2). @return HasOne<PriceOffer, $this> */
    public function openOffer(): HasOne
    {
        return $this->hasOne(PriceOffer::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $q) => $q->where('status', OfferStatus::Pending),
        );
    }

    /** @return HasOne<PriceOffer, $this> */
    public function latestOffer(): HasOne
    {
        return $this->hasOne(PriceOffer::class)->latestOfMany();
    }

    /**
     * The order's current shipment: the newest row. It is the active one,
     * unless the order was cancelled (then it is the cancelled one). An
     * order has at most one shipment that is not cancelled; earlier rows
     * were cancelled by a reschedule (see shipments()).
     *
     * @return HasOne<Shipment, $this>
     */
    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->latest('id');
    }

    /** Every shipment, cancelled ones included, newest first. @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at')->orderBy('id');
    }

    /**
     * Orders that belong to one customer. Use it on every buyer query:
     * `Order::forCustomer(auth()->user()->customer)`. A null customer matches nothing.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForCustomer(Builder $query, Customer|int|null $customer): void
    {
        $id = $customer instanceof Customer ? $customer->getKey() : $customer;

        $id === null ? $query->whereRaw('1 = 0') : $query->where('customer_id', $id);
    }

    /**
     * Orders whose qty is allocated: accepted but not shipped (R1).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAllocated(Builder $query): void
    {
        $query->whereIn('status', OrderStatus::allocatedStatuses());
    }

    /**
     * @param  Builder<self>  $query
     * @param  OrderStatus|list<OrderStatus>  $status
     */
    public function scopeInStatus(Builder $query, OrderStatus|array $status): void
    {
        $query->whereIn('status', is_array($status) ? $status : [$status]);
    }
}
