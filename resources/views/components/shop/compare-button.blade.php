{{--
    Adds the product to / removes it from the comparison list. Works as a plain form without JavaScript;
    with Alpine it updates $store.compare in place. variant: "card" (small link-style) or "page" (outlined button).
--}}
@props(['product', 'variant' => 'card'])
@php
    $inList = in_array($product->id, app(\App\Services\CompareService::class)->ids(), true);
    $classes = $variant === 'page'
        ? 'inline-flex w-full items-center justify-center gap-2 rounded-xl border px-5 py-3.5 text-base font-semibold transition sm:w-auto'
        : 'inline-flex items-center gap-1.5 rounded-md px-1.5 py-1 -ml-1.5 text-xs font-medium transition sm:text-sm';
    $on = $variant === 'page' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'text-indigo-600';
    $off = $variant === 'page' ? 'border-gray-300 bg-white text-gray-700 hover:border-indigo-400 hover:text-indigo-600' : 'text-gray-500 hover:text-indigo-600';
@endphp
<form method="POST" action="{{ $inList ? route('compare.destroy', $product->id) : route('compare.store', $product->id) }}"
      x-data="{ id: {{ $product->id }} }" @submit.prevent="$store.compare.toggle($el)"
      data-id="{{ $product->id }}" data-add="{{ route('compare.store', $product->id) }}" data-remove="{{ route('compare.destroy', $product->id) }}"
      {{ $attributes->merge(['class' => 'relative z-10']) }} data-compare-button>
    @csrf
    @if ($inList)
        @method('DELETE')
    @endif
    <button type="submit" aria-pressed="{{ $inList ? 'true' : 'false' }}" :aria-pressed="$store.compare.has(id).toString()"
            :disabled="$store.compare.busy"
            class="{{ $classes }} {{ $inList ? $on : $off }}"
            :class="$store.compare.has(id) ? @js($on) : @js($off)">
        <svg class="{{ $variant === 'page' ? 'h-5 w-5' : 'h-4 w-4' }} shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path x-show="! $store.compare.has(id)" @if ($inList) style="display: none" @endif stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
            <path x-show="$store.compare.has(id)" @unless ($inList) style="display: none" @endunless stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
        </svg>
        <span x-text="$store.compare.has(id) ? @js(__('Added to compare')) : @js(__('Compare'))">{{ $inList ? __('Added to compare') : __('Compare') }}</span>
    </button>
</form>
