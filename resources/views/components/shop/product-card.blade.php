{{-- Expects a product loaded with Product::withCardData(). --}}
@props(['product'])
@php
    $variant = $product->cheapestVariant;
    $image = $product->getFirstMediaUrl('images', 'thumb');
    $discount = $variant && $variant->compare_at_price > $variant->price
        ? (int) round(100 - $variant->price * 100 / $variant->compare_at_price)
        : 0;
    $rating = $product->approved_reviews_avg_rating ? round((float) $product->approved_reviews_avg_rating, 1) : null;
@endphp
<article class="group relative flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white p-3 transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-lg sm:p-4" data-product="{{ $product->id }}">
    <div class="relative mb-3 flex aspect-square items-center justify-center overflow-hidden rounded-lg bg-gray-50">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $product->name }}" class="h-full w-full object-contain transition duration-300 group-hover:scale-105" loading="lazy">
        @else
            <svg class="h-16 w-16 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true">
                <rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" />
            </svg>
        @endif

        <div class="absolute left-2 top-2 flex flex-col items-start gap-1">
            @if ($discount > 0)
                <span class="rounded-md bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white">-{{ $discount }}%</span>
            @endif
            @if ($product->is_featured)
                <span class="rounded-md bg-amber-400 px-1.5 py-0.5 text-xs font-semibold text-amber-950">{{ __('Hot') }}</span>
            @endif
        </div>
        @unless ($product->in_stock)
            <span class="absolute inset-x-0 bottom-0 bg-gray-900/70 py-1 text-center text-xs font-medium text-white">{{ __('Out of stock') }}</span>
        @endunless
    </div>

    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ $product->brand?->name }}</p>
    <h3 class="mt-1 line-clamp-2 min-h-[2.5rem] text-sm font-medium text-gray-900 group-hover:text-indigo-600 sm:text-base sm:min-h-[3rem]">
        {{-- The link covers the whole card. --}}
        <a href="{{ route('products.show', $product->slug) }}" class="after:absolute after:inset-0">{{ $product->name }}</a>
    </h3>

    @if ($rating)
        <p class="mt-1 flex items-center gap-1 text-xs text-gray-500" title="{{ __(':rating out of 5', ['rating' => $rating]) }}">
            <svg class="h-3.5 w-3.5 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.07 3.29a1 1 0 00.95.69h3.46c.97 0 1.37 1.24.59 1.81l-2.8 2.03a1 1 0 00-.36 1.12l1.07 3.29c.3.92-.75 1.69-1.54 1.12l-2.8-2.03a1 1 0 00-1.17 0l-2.8 2.03c-.78.57-1.83-.2-1.53-1.12l1.07-3.29a1 1 0 00-.36-1.12L2.98 8.72c-.78-.57-.38-1.81.59-1.81h3.46a1 1 0 00.95-.69l1.07-3.29z" /></svg>
            <span class="font-medium text-gray-700">{{ $rating }}</span>
            <span>({{ $product->approved_reviews_count }})</span>
        </p>
    @endif

    @if ($variant)
        <div class="mt-auto pt-3">
            @if ($product->active_variants_count > 1)
                <span class="text-xs text-gray-500">{{ __('From') }}</span>
            @endif
            <span class="text-base font-bold text-red-600 sm:text-lg">{{ format_vnd($variant->price) }}</span>
            @if ($discount > 0)
                <span class="block text-xs text-gray-400 line-through sm:text-sm">{{ format_vnd($variant->compare_at_price) }}</span>
            @endif
        </div>
    @endif

    <x-shop.compare-button :product="$product" class="mt-2" />
</article>
