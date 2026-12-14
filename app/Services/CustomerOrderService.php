<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** The customer's side of their orders: listing, finding one of their own, and buying it again. */
class CustomerOrderService
{
    public const PER_PAGE = 10;

    public function __construct(private CartService $cart) {}

    /** @return LengthAwarePaginator<int, Order> newest first, with the first items for thumbnails */
    public function list(User $user, ?OrderStatus $status = null): LengthAwarePaginator
    {
        return $user->orders()
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->withSum('items', 'quantity')
            ->with(['items' => fn ($q) => $q->orderBy('id')->with(['product' => fn ($p) => $p->with('media')])])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** @return array<string, int> status value => number of the customer's orders */
    public function countsByStatus(User $user): array
    {
        return $user->orders()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** One of the customer's orders by code; another customer's order is "not found". */
    public function find(User $user, string $code): ?Order
    {
        return $user->orders()->where('code', $code)->first();
    }

    /**
     * Put the order's products back in the cart at their current price (quantities capped as usual).
     *
     * @return array{added: int, skipped: int} lines added (fully or partly) and lines no longer buyable
     */
    public function reorder(Order $order): array
    {
        $variants = ProductVariant::query()
            ->whereKey($order->items()->whereNotNull('product_variant_id')->pluck('product_variant_id')->all())
            ->get()->keyBy('id');
        $added = $skipped = 0;

        foreach ($order->items()->orderBy('id')->get() as $item) {
            $variant = $variants->get($item->product_variant_id);
            $ok = $variant && $this->cart->add($variant, $item->quantity)->result->ok();
            $ok ? $added++ : $skipped++;
        }

        return ['added' => $added, 'skipped' => $skipped];
    }
}
