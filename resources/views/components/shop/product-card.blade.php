@props(['product'])
@php
    $variant = $product->defaultVariant;
    $image = $product->getFirstMediaUrl('images', 'thumb');
@endphp
<div class="group flex flex-col rounded-lg border bg-white p-4 transition hover:shadow-md">
    <div class="mb-3 flex aspect-square items-center justify-center overflow-hidden rounded bg-gray-50">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $product->name }}" class="h-full w-full object-contain" loading="lazy">
        @else
            <span class="text-4xl text-gray-300" aria-hidden="true">▢</span>
        @endif
    </div>
    <p class="text-xs uppercase text-gray-400">{{ $product->brand?->name }}</p>
    <h3 class="mt-1 line-clamp-2 font-medium group-hover:text-indigo-600">{{ $product->name }}</h3>
    @if ($variant)
        <div class="mt-auto pt-3">
            <span class="font-semibold text-red-600">{{ format_vnd($variant->price) }}</span>
            @if ($variant->compare_at_price > $variant->price)
                <span class="ml-1 text-sm text-gray-400 line-through">{{ format_vnd($variant->compare_at_price) }}</span>
            @endif
        </div>
    @endif
</div>
