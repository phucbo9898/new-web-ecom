<?php

namespace App\Models;

use App\Enums\SerialStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One physical unit identified by IMEI/serial; used for warranty lookup. */
#[Fillable(['product_variant_id', 'serial_number', 'status', 'order_item_id', 'sold_at', 'warranty_expires_at', 'note'])]
class ProductSerial extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => SerialStatus::class,
            'sold_at' => 'datetime',
            'warranty_expires_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function isUnderWarranty(): bool
    {
        return $this->warranty_expires_at?->isFuture() ?? false;
    }
}
