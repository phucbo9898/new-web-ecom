<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['order_id', 'from_status', 'to_status', 'changed_by_type', 'changed_by_id', 'note'])]
class OrderStatusHistory extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'from_status' => OrderStatus::class,
            'to_status' => OrderStatus::class,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Admin, User, or null when changed by the system (e.g. payment timeout). */
    public function changedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
