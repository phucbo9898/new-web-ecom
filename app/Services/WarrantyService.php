<?php

namespace App\Services;

use App\Enums\WarrantyStatus;
use App\Models\Product;
use App\Models\ProductSerial;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Public warranty lookup by IMEI/serial. Tells what the unit is and how long its warranty lasts,
 * never who bought it or in which order.
 */
class WarrantyService
{
    /** Serial numbers are letters and digits; spaces, dashes, dots and slashes people type are dropped. */
    public static function normalize(mixed $input): string
    {
        return is_string($input) ? Str::upper((string) preg_replace('/[\s\-.\/]+/u', '', $input)) : '';
    }

    public static function isWellFormed(string $number): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{5,30}$/', $number);
    }

    /**
     * @return array{status: WarrantyStatus, serial: string, product: string, variant: string, image: string, url: ?string,
     *               months: int, soldAt: ?CarbonInterface, expiresAt: ?CarbonInterface, daysLeft: int, elapsedPercent: int}|null
     *         null when the number is unknown
     */
    public function lookup(string $number): ?array
    {
        $serial = ProductSerial::query()
            ->where('serial_number', $number)
            ->with(['orderItem', 'variant.options', 'variant.product' => fn ($query) => $query->withTrashed()->with('media')])
            ->first();

        if ($serial === null) {
            return null;
        }

        $variant = $serial->variant;
        $product = $variant?->product;
        $item = $serial->orderItem;

        // The months sold with (order snapshot) win over the product's current setting.
        $months = (int) ($item?->warranty_months ?: $product?->warranty_months ?: 0);
        $expiresAt = $serial->warranty_expires_at
            ?? ($serial->sold_at && $months ? $serial->sold_at->copy()->addMonthsNoOverflow($months) : null);

        $status = WarrantyStatus::forSerial($serial->status, $expiresAt, $months > 0 || $serial->warranty_expires_at !== null);
        $sold = in_array($status, [WarrantyStatus::Active, WarrantyStatus::Expired, WarrantyStatus::None], true);

        $total = $serial->sold_at && $expiresAt ? max(1, $serial->sold_at->diffInDays($expiresAt)) : 0;
        $elapsed = $serial->sold_at ? (int) $serial->sold_at->diffInDays(now()) : 0;

        return [
            'status' => $status,
            'serial' => $serial->serial_number,
            // The live, translated name when the product still exists; else the name it was sold under.
            'product' => $product?->name ?? $item?->product_name ?? '',
            'variant' => $variant?->optionLabel() ?: (string) $item?->variant_name,
            'image' => (string) $product?->getFirstMediaUrl('images', 'thumb'),
            'url' => $product && Product::query()->visible()->whereKey($product->id)->exists()
                ? route('products.show', $product->slug)
                : null,
            'months' => $months,
            'soldAt' => $sold ? $serial->sold_at : null,
            'expiresAt' => $sold ? $expiresAt : null,
            'daysLeft' => $status === WarrantyStatus::Active ? (int) ceil(now()->diffInDays($expiresAt)) : 0,
            'elapsedPercent' => $status === WarrantyStatus::Active && $total ? min(100, (int) round($elapsed * 100 / $total)) : 100,
        ];
    }
}
