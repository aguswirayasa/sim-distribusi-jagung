<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use Database\Factories\ShipmentStatusLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in a shipment's history. Written by ShipmentService only. */
#[Fillable(['shipment_id', 'status', 'changed_by', 'changed_at', 'note'])]
#[WithoutTimestamps]
class ShipmentStatusLog extends Model
{
    /** @use HasFactory<ShipmentStatusLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
