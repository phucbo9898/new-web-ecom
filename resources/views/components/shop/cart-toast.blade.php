{{--
    "Added to cart" toast shown on every shop page; seeds $store.cart with the item count and
    shows the `cart_message` flash left by plain form posts. $count comes from CartService::count().
--}}
@props(['count' => 0])
<script>
    window.cartState = @js([
        'count' => $count,
        'flash' => session('cart_message'),
        'messages' => ['error' => __('Something went wrong. Please try again.')],
    ]);
</script>

<div x-data x-show="$store.cart.message" x-cloak x-transition.opacity data-cart-toast
     class="fixed inset-x-4 top-4 z-50 mx-auto max-w-md sm:left-auto sm:right-6 sm:mx-0" role="status" aria-live="polite">
    <div class="flex items-start gap-3 rounded-xl border bg-white p-4 shadow-lg"
         :class="{ 'border-green-200': $store.cart.message?.level === 'success', 'border-amber-200': $store.cart.message?.level === 'warning', 'border-red-200': $store.cart.message?.level === 'error' }">
        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full"
              :class="{ 'bg-green-100 text-green-700': $store.cart.message?.level === 'success', 'bg-amber-100 text-amber-700': $store.cart.message?.level === 'warning', 'bg-red-100 text-red-700': $store.cart.message?.level === 'error' }">
            <svg x-show="$store.cart.message?.level === 'success'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
            <svg x-show="$store.cart.message?.level !== 'success'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 8v5m0 3.5v.01" /></svg>
        </span>
        <div class="min-w-0 flex-1 text-sm">
            <p class="text-gray-800" x-text="$store.cart.message?.text"></p>
            @unless (route_is('cart.index'))
                <a href="{{ route('cart.index') }}" x-show="$store.cart.count > 0"
                   class="mt-2 inline-flex items-center gap-1 font-semibold text-indigo-600 hover:text-indigo-700">
                    {{ __('View cart') }} <span>(<span x-text="$store.cart.count"></span>)</span> <span aria-hidden="true">→</span>
                </a>
            @endunless
        </div>
        <button type="button" @click="$store.cart.dismiss()" class="text-gray-400 hover:text-gray-600" aria-label="{{ __('Close') }}">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>
    </div>
</div>
