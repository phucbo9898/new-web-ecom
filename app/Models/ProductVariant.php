<?php

namespace App\Models;

use App\Enums\SerialStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sellable unit of a product. Prices are integers in VND. */
#[Fillable(['product_id', 'sku', 'price', 'compare_at_price', 'cost_price', 'stock', 'is_default', 'is_active', 'sort_order'])]
class ProductVariant extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'cost_price' => 'integer',
            'stock' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Variant options, e.g. Storage: 256GB, Color: Black. */
    public function options(): BelongsToMany
    {
        return $this->belongsToMany(AttributeValue::class)->with('attribute');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function availableSerials(): HasMany
    {
        return $this->serials()->where('status', SerialStatus::InStock);
    }

    /** e.g. "256GB / Black" in the current locale. */
    public function optionLabel(): string
    {
        return $this->options->sortBy(fn (AttributeValue $v) => $v->attribute->sort_order)->pluck('value')->implode(' / ');
    }

    public function isInStock(): bool
    {
        return $this->is_active && $this->stock > 0;
    }
}
