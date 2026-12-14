{{--
    Comparison page. Expects $products (CompareService::products(), max CompareService::MAX, one category),
    $rows (CompareService::rows()) and $category (the products' category, or null when the list is empty).
--}}
@php
    $max = \App\Services\CompareService::MAX;
    $groups = [
        'general' => __('Overview'),
        'options' => __('Versions'),
        'specs' => __('Specifications'),
    ];
    $rowsByGroup = collect($rows)->groupBy('group');
@endphp

<x-app-layout :title="__('Compare products')" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8" x-data="{ onlyDiff: false }">
        <nav class="mb-4 text-sm text-gray-500" aria-label="{{ __('Breadcrumb') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-indigo-600">{{ __('Home') }}</a></li>
                <li aria-hidden="true">›</li>
                <li class="font-medium text-gray-900" aria-current="page">{{ __('Compare products') }}</li>
            </ol>
        </nav>

        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('Compare products') }}</h1>
                @if ($category)
                    <p class="mt-1 text-sm text-gray-500">
                        {{ __('Category') }}: <a href="{{ route('categories.show', $category->slug) }}" class="font-medium text-indigo-600 hover:text-indigo-700">{{ $category->name }}</a>
                        · {{ __(':count of :max products', ['count' => $products->count(), 'max' => $max]) }}
                    </p>
                @endif
            </div>
            @if ($products->isNotEmpty())
                <div class="flex items-center gap-4">
                    @if ($products->count() > 1)
                        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" x-model="onlyDiff" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" data-only-diff>
                            {{ __('Show differences only') }}
                        </label>
                    @endif
                    <form method="POST" action="{{ route('compare.clear') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm font-medium text-gray-500 hover:text-red-600">{{ __('Clear all') }}</button>
                    </form>
                </div>
            @endif
        </div>

        @if ($products->isEmpty())
            <div class="rounded-2xl bg-white px-6 py-16 text-center shadow-sm" data-compare-empty>
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-indigo-50 text-indigo-600">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h6v14H4zM14 5h6v14h-6zM12 3v18" /></svg>
                </span>
                <h2 class="mt-4 text-lg font-semibold text-gray-900">{{ __('No products to compare yet') }}</h2>
                <p class="mx-auto mt-2 max-w-md text-sm text-gray-500">{{ __('Press “Compare” on a product to add it. You can compare up to :max products of the same category.', ['max' => $max]) }}</p>
                <a href="{{ route('products.index') }}" class="mt-6 inline-flex rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">{{ __('Browse products') }}</a>
            </div>
        @else
            @if ($products->count() === 1)
                <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">{{ __('Add at least one more product to compare') }}</p>
            @endif

            <div class="overflow-x-auto rounded-2xl bg-white shadow-sm">
                <table class="w-full min-w-[36rem] table-fixed border-collapse text-sm" data-compare-table>
                    <colgroup>
                        <col class="w-28 sm:w-48">
                        @for ($i = 0; $i < $max; $i++)
                            <col>
                        @endfor
                    </colgroup>
                    <thead>
                        <tr class="align-top">
                            <th scope="col" class="sticky left-0 z-10 bg-white p-4 text-left text-xs font-medium uppercase tracking-wide text-gray-400">
                                <span class="sr-only">{{ __('Product') }}</span>
                            </th>
                            @foreach ($products as $product)
                                @php $variant = $product->cheapestVariant; @endphp
                                <th scope="col" class="relative border-l border-gray-100 p-4 text-left font-normal" data-compare-product="{{ $product->id }}">
                                    <form method="POST" action="{{ route('compare.destroy', $product->id) }}" class="absolute right-2 top-2">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-full p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="{{ __('Remove') }} {{ $product->name }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                        </button>
                                    </form>
                                    <a href="{{ route('products.show', $product->slug) }}" class="group block">
                                        <span class="mx-auto mb-3 flex aspect-square max-w-[10rem] items-center justify-center overflow-hidden rounded-lg bg-gray-50">
                                            @if ($image = $product->getFirstMediaUrl('images', 'thumb'))
                                                <img src="{{ $image }}" alt="{{ $product->name }}" class="h-full w-full object-contain transition group-hover:scale-105">
                                            @else
                                                <svg class="h-14 w-14 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" /></svg>
                                            @endif
                                        </span>
                                        <span class="line-clamp-2 font-semibold text-gray-900 group-hover:text-indigo-600 sm:text-base">{{ $product->name }}</span>
                                    </a>
                                    @if ($variant)
                                        <p class="mt-1 text-base font-bold text-red-600 sm:text-lg">
                                            @if ($product->active_variants_count > 1)
                                                <span class="text-xs font-normal text-gray-500">{{ __('From') }}</span>
                                            @endif
                                            {{ format_vnd($variant->price) }}
                                        </p>
                                    @endif
                                    <a href="{{ route('products.show', $product->slug) }}" class="mt-3 inline-flex rounded-lg border border-indigo-600 px-3 py-1.5 text-xs font-semibold text-indigo-600 hover:bg-indigo-50 sm:text-sm">{{ __('View details') }}</a>
                                </th>
                            @endforeach
                            @for ($i = $products->count(); $i < $max; $i++)
                                <th scope="col" class="border-l border-gray-100 p-4 font-normal">
                                    {{-- Opens the product picker; without JavaScript it goes to the category page. --}}
                                    <a href="{{ route('categories.show', $products->first()->category->slug) }}" @click.prevent="$store.compare.openPicker()"
                                       class="mx-auto flex aspect-square w-full max-w-[10rem] flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-gray-200 text-sm text-gray-400 transition hover:border-indigo-300 hover:text-indigo-600" data-compare-add>
                                        <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                                        {{ __('Add a product') }}
                                    </a>
                                </th>
                            @endfor
                        </tr>
                    </thead>
                    @foreach ($groups as $group => $heading)
                        @continue(! $rowsByGroup->has($group))
                        <tbody>
                            <tr>
                                <th colspan="{{ $max + 1 }}" scope="colgroup" class="bg-gray-100 px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">{{ $heading }}</th>
                            </tr>
                            @foreach ($rowsByGroup[$group] as $row)
                                <tr class="border-t border-gray-100 align-top" data-compare-row @if ($row['same']) data-same x-show="! onlyDiff" @endif>
                                    <th scope="row" class="sticky left-0 bg-white px-3 py-3 text-left font-medium text-gray-500 sm:px-4">{{ $row['label'] }}</th>
                                    @foreach ($row['values'] as $value)
                                        <td @class(['border-l border-gray-100 px-4 py-3', 'text-gray-900' => $value !== '', 'text-gray-300' => $value === '', 'bg-amber-50/40' => ! $row['same'] && $products->count() > 1])>{{ $value !== '' ? $value : '—' }}</td>
                                    @endforeach
                                    @for ($i = count($row['values']); $i < $max; $i++)
                                        <td class="border-l border-gray-100"></td>
                                    @endfor
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
