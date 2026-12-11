<?php

namespace App\Models;

use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/** value is a percentage (1-100) for percent coupons, or VND for fixed coupons. */
#[Fillable([
    'code', 'description', 'type', 'value', 'max_discount', 'min_order_amount',
    'usage_limit', 'usage_limit_per_user', 'starts_at', 'expires_at', 'is_active',
])]
class Coupon extends Model
{
    use HasFactory, HasTranslations;

    public array $translatable = ['description'];

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'max_discount' => 'integer',
            'min_order_amount' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }
}
