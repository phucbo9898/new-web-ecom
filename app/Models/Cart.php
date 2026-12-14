<?php

namespace App\Models;

use App\Services\CartService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's cart (user_id) or a guest's (id kept in the session, session_id for reference).
 * Guest carts are merged into the customer's cart on login (CartService); old ones are pruned.
 */
#[Fillable(['user_id', 'session_id'])]
class Cart extends Model
{
    use MassPrunable;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /** Guest carts nobody touched for CartService::GUEST_CART_DAYS (`model:prune`, scheduled daily). */
    public function prunable(): Builder
    {
        return static::query()->whereNull('user_id')->where('updated_at', '<', now()->subDays(CartService::GUEST_CART_DAYS));
    }
}
