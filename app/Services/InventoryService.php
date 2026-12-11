<?php

namespace App\Services;

use App\Enums\SerialStatus;
use App\Models\ProductVariant;

/** Stock rules. For serial-tracked products a variant's stock is the number of its in-stock IMEIs. */
class InventoryService
{
    /** Recount stock from in-stock serials (serial-tracked products only). */
    public function syncStock(ProductVariant $variant): void
    {
        $variant->forceFill([
            'stock' => $variant->serials()->where('status', SerialStatus::InStock)->count(),
        ])->save();
    }
}
