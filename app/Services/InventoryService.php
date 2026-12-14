<?php

namespace App\Services;

use App\Enums\SerialStatus;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stock rules. For serial-tracked products a variant's stock is the number of its in-stock IMEIs,
 * so every IMEI change recounts it while the variant row is locked.
 */
class InventoryService
{
    /** Statuses staff may set by hand; reserved/sold belong to orders. */
    public const MANUAL_STATUSES = [SerialStatus::InStock, SerialStatus::Defective];

    /** Recount stock from in-stock serials (serial-tracked products only). */
    public function syncStock(ProductVariant $variant): void
    {
        $variant->forceFill([
            'stock' => $variant->serials()->where('status', SerialStatus::InStock)->count(),
        ])->save();
    }

    /**
     * @param  list<string>  $numbers  already validated and normalized
     */
    public function addSerials(ProductVariant $variant, array $numbers): void
    {
        DB::transaction(function () use ($variant, $numbers) {
            $variant = ProductVariant::lockForUpdate()->findOrFail($variant->id);

            foreach ($numbers as $number) {
                $variant->serials()->create(['serial_number' => $number, 'status' => SerialStatus::InStock]);
            }

            $this->syncStock($variant);
        });
    }

    /**
     * Staff may set a unit in stock or defective by hand unless an order holds it. A returned unit (refunded
     * order) still points at its order until the warehouse has checked it.
     */
    public function canEdit(ProductSerial $serial): bool
    {
        return $serial->status === SerialStatus::Returned
            || ($serial->order_item_id === null && in_array($serial->status, self::MANUAL_STATUSES, true));
    }

    /** Units that were never sold through an order can be deleted (typos, units that never arrived). */
    public function canRemove(ProductSerial $serial): bool
    {
        return $serial->order_item_id === null && $this->canEdit($serial);
    }

    public function changeStatus(ProductSerial $serial, SerialStatus $status, ?string $note = null): void
    {
        if (! $this->canEdit($serial) || ! in_array($status, self::MANUAL_STATUSES, true)) {
            throw new InvalidArgumentException("Serial {$serial->serial_number} cannot be set to {$status->value}.");
        }

        DB::transaction(function () use ($serial, $status, $note) {
            $variant = ProductVariant::lockForUpdate()->findOrFail($serial->product_variant_id);
            $changes = ['status' => $status, 'note' => $note ?? $serial->note];
            if ($serial->status === SerialStatus::Returned) {
                // Checked by the warehouse: the unit leaves its old order and starts afresh.
                $changes += ['order_item_id' => null, 'sold_at' => null, 'warranty_expires_at' => null];
            }
            $serial->update($changes);
            $this->syncStock($variant);
        });
    }

    public function removeSerial(ProductSerial $serial): void
    {
        if (! $this->canRemove($serial)) {
            throw new InvalidArgumentException("Serial {$serial->serial_number} cannot be removed.");
        }

        DB::transaction(function () use ($serial) {
            $variant = ProductVariant::lockForUpdate()->findOrFail($serial->product_variant_id);
            $serial->delete();
            $this->syncStock($variant);
        });
    }
}
