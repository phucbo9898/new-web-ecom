{{--
    Comparison page. Expects $products (CompareService::products(), max CompareService::MAX, one category),
    $rows (CompareService::rows()) and $category (the products' category, or null when the list is empty).

    Layout: always MAX equal columns, so nothing scrolls sideways. On small screens each property's name is a
    full-width line above its values; from lg up it moves into a label column on the left. A compact copy of
    the product header sticks to the top once the full header has scrolled away.
--}}
@php
    $max = \App\Services\CompareService::MAX;
    $groups = [
        'general' => __('Overview'),
        'options' => __('Versions'),
        'specs' => __('Specifications'),
    ];
    $rowsByGroup = collect($rows)->groupBy('group');
    $comparing = $products->count() > 1;
    $emptySlots = $max - $products->count();
    $categoryUrl = $category ? route('categories.show', $category->slug) : route('products.index');

    // The lowest price gets a badge, unless every product costs the same.
    $prices = $products->mapWithKeys(fn ($p) => [$p->id => $p->cheapestVariant?->price])->filter(fn ($price) => $price !== null);
    $bestPriceId = $comparing && $prices->unique()->count() > 1 ? $prices->sort()->keys()->first() : null;

    $grid = 'grid grid-cols-3 lg:grid-cols-[13rem_repeat(3,minmax(0,1fr))]';
    $phone = '<svg class="h-1/2 w-1/2 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" /></svg>';
    $plus = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>';
@endphp

<x-app-layout :title="__('Compare products')" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8" x-data="comparePage" data-compare-page>
        <nav class="mb-4 text-sm text-gray-500" aria-label="{{ __('Breadcrumb') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-indigo-600">{{ __('Home') }}</a></li>
                <li aria-hidden="true">›</li>
                <li class="font-medium text-gray-900" aria-current="page">{{ __('Compare products') }}</li>
            </ol>
        </nav>

        <div class="mb-4 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('Compare products') }}</h1>
                @if ($category)
                    <p class="mt-1 text-sm text-gray-500">
                        {{ __('Category') }}: <a href="{{ $categoryUrl }}" class="font-medium text-indigo-600 hover:text-indigo-700">{{ $category->name }}</a>
                        · {{ __(':count of :max products', ['count' => $products->count(), 'max' => $max]) }}
                    </p>
                @endif
            </div>
            @if ($products->isNotEmpty())
                <div class="flex items-center gap-4">
                    @if ($comparing)
                        <label class="inline-flex cursor-pointer select-none items-center gap-2 text-sm font-medium text-gray-700">
                            <span class="relative inline-flex h-5 w-9 shrink-0 items-center">
                                <input type="checkbox" x-model="onlyDiff" class="peer sr-only" data-only-diff>
                                <span class="absolute inset-0 rounded-full bg-gray-300 transition peer-checked:bg-indigo-600 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500 peer-focus-visible:ring-offset-2"></span>
                                <span class="absolute left-0.5 h-4 w-4 rounded-full bg-white shadow transition peer-checked:translate-x-4"></span>
                            </span>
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
            @if (! $comparing)
                <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">{{ __('Add at least one more product to compare') }}</p>
            @endif

            {{-- Compact header, fixed to the top while the full one is out of view. --}}
            <div x-show="stuck" x-cloak x-transition.opacity class="fixed inset-x-0 top-0 z-30 border-b border-gray-200 bg-white/95 shadow-md backdrop-blur" aria-hidden="true">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="{{ $grid }}">
                        <div class="hidden items-center px-4 text-sm font-semibold text-gray-900 lg:flex">{{ __('Compare products') }}</div>
                        @foreach ($products as $product)
                            <a href="{{ route('products.show', $product->slug) }}" tabindex="-1" @class(['flex min-w-0 items-center gap-2 border-gray-100 px-2 py-2 sm:px-3 lg:border-l', 'border-l' => ! $loop->first])>
                                <span class="hidden h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-md bg-gray-50 sm:flex">
                                    @if ($image = $product->getFirstMediaUrl('images', 'thumb'))
                                        <img src="{{ $image }}" alt="" class="h-full w-full object-contain">
                                    @else
                                        {!! $phone !!}
                                    @endif
                                </span>
                                <span class="min-w-0">
                                    <span class="line-clamp-1 text-xs font-semibold text-gray-900 sm:text-sm">{{ $product->name }}</span>
                                    @if ($product->cheapestVariant)
                                        <span class="block whitespace-nowrap text-xs font-bold text-red-600 sm:text-sm">{{ format_vnd($product->cheapestVariant->price) }}</span>
                                    @endif
                                </span>
                            </a>
                        @endforeach
                        @for ($i = 0; $i < $emptySlots; $i++)
                            <button type="button" tabindex="-1" @click="$store.compare.openPicker()" class="flex items-center justify-center gap-1 border-l border-gray-100 px-2 py-2 text-xs font-medium text-gray-400 hover:text-indigo-600 sm:text-sm">
                                {!! $plus !!}<span class="hidden sm:inline">{{ __('Add a product') }}</span>
                            </button>
                        @endfor
                    </div>
                </div>
            </div>

            <div class="rounded-2xl bg-white shadow-sm" data-compare-table>
                {{-- Product header --}}
                <div class="{{ $grid }} rounded-t-2xl" x-ref="header">
                    <div class="hidden flex-col justify-end gap-2 p-4 text-sm text-gray-500 lg:flex">
                        @if ($comparing)
                            <p class="flex items-center gap-2"><span class="h-2 w-2 shrink-0 rounded-full bg-indigo-500"></span>{{ __('Properties that differ') }}</p>
                        @endif
                        <p>{{ __('Up to :max products of the same category.', ['max' => $max]) }}</p>
                    </div>
                    @foreach ($products as $product)
                        @php $variant = $product->cheapestVariant; @endphp
                        <div @class(['relative flex flex-col border-gray-100 p-2.5 sm:p-4 lg:border-l', 'border-l' => ! $loop->first]) data-compare-product="{{ $product->id }}">
                            <form method="POST" action="{{ route('compare.destroy', $product->id) }}" class="absolute right-1.5 top-1.5 z-10 sm:right-2 sm:top-2">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="flex h-7 w-7 items-center justify-center rounded-full bg-white/90 text-gray-400 shadow-sm ring-1 ring-gray-200 transition hover:bg-red-50 hover:text-red-600 hover:ring-red-200" aria-label="{{ __('Remove') }} {{ $product->name }}">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                </button>
                            </form>
                            <a href="{{ route('products.show', $product->slug) }}" class="group block">
                                <span class="mx-auto flex aspect-square w-full max-w-[9rem] items-center justify-center overflow-hidden rounded-xl bg-gray-50">
                                    @if ($image = $product->getFirstMediaUrl('images', 'thumb'))
                                        <img src="{{ $image }}" alt="{{ $product->name }}" class="h-full w-full object-contain transition group-hover:scale-105">
                                    @else
                                        {!! $phone !!}
                                    @endif
                                </span>
                                @if ($product->brand)
                                    <span class="mt-3 block text-[11px] font-medium uppercase tracking-wide text-gray-400 sm:text-xs">{{ $product->brand->name }}</span>
                                @endif
                                <span class="mt-0.5 line-clamp-2 min-h-[2.5rem] text-sm font-semibold leading-5 text-gray-900 group-hover:text-indigo-600 sm:min-h-[3rem] sm:text-base sm:leading-6">{{ $product->name }}</span>
                            </a>
                            @if ($variant)
                                <p class="mt-1 whitespace-nowrap text-[13px] font-bold text-red-600 sm:text-lg" data-compare-price="{{ $product->id }}">
                                    @if ($product->active_variants_count > 1)
                                        <span class="block text-xs font-normal text-gray-500 sm:inline">{{ __('From') }}</span>
                                    @endif
                                    {{ format_vnd($variant->price) }}
                                </p>
                                @if ($variant->compare_at_price > $variant->price)
                                    <p class="hidden text-sm text-gray-400 line-through sm:block">{{ format_vnd($variant->compare_at_price) }}</p>
                                @endif
                            @endif
                            <div class="mt-1.5 min-h-[1.5rem]">
                                @if ($bestPriceId === $product->id)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-semibold text-green-700 ring-1 ring-green-200 sm:text-xs" data-best-price>
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                        {{ __('Best price') }}
                                    </span>
                                @endif
                            </div>
                            <a href="{{ route('products.show', $product->slug) }}" class="mt-auto inline-flex items-center justify-center rounded-lg bg-indigo-600 px-2 py-2 text-xs font-semibold text-white transition hover:bg-indigo-700 sm:text-sm">{{ __('View details') }}</a>
                        </div>
                    @endforeach
                    @for ($i = 0; $i < $emptySlots; $i++)
                        <div class="flex border-l border-gray-100 p-2.5 sm:p-4">
                            {{-- Opens the product picker; without JavaScript it goes to the category page. --}}
                            <a href="{{ $categoryUrl }}" @click.prevent="$store.compare.openPicker()" data-compare-add
                               class="flex w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-gray-200 px-2 py-8 text-center text-xs font-medium text-gray-400 transition hover:border-indigo-300 hover:bg-indigo-50/50 hover:text-indigo-600 sm:text-sm">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-500">{!! $plus !!}</span>
                                {{ __('Add a product') }}
                            </a>
                        </div>
                    @endfor
                </div>

                {{-- Property groups --}}
                @foreach ($groups as $group => $heading)
                    @continue(! $rowsByGroup->has($group))
                    @php $differences = $rowsByGroup[$group]->where('same', false)->count(); @endphp
                    <section class="border-t border-gray-200" data-compare-group="{{ $group }}" @if ($comparing && ! $differences) x-show="! onlyDiff" @endif>
                        <h2>
                            <button type="button" @click="toggle('{{ $group }}')" :aria-expanded="isOpen('{{ $group }}').toString()" aria-expanded="true"
                                    class="flex w-full items-center justify-between gap-3 bg-gray-50 px-3 py-3 text-left sm:px-4">
                                <span class="text-sm font-bold uppercase tracking-wide text-gray-800">{{ $heading }}</span>
                                <span class="flex items-center gap-3">
                                    @if ($comparing && $differences)
                                        <span class="text-xs font-medium text-indigo-600">{{ trans_choice(':count difference|:count differences', $differences, ['count' => $differences]) }}</span>
                                    @endif
                                    <svg class="h-4 w-4 text-gray-500 transition" :class="isOpen('{{ $group }}') || '-rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                                </span>
                            </button>
                        </h2>
                        <div x-show="isOpen('{{ $group }}')">
                            @foreach ($rowsByGroup[$group] as $row)
                                @php $differs = $comparing && ! $row['same']; @endphp
                                <div class="{{ $grid }} border-t border-gray-100" data-compare-row @if ($row['same']) data-same x-show="! onlyDiff" @endif>
                                    <div class="col-span-3 flex items-center gap-1.5 px-3 pb-0.5 pt-3 text-xs font-medium text-gray-500 sm:px-4 lg:col-span-1 lg:py-3.5 lg:text-sm">
                                        {{ $row['label'] }}
                                        @if ($differs)
                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-indigo-500" title="{{ __('Differs') }}"></span>
                                        @endif
                                    </div>
                                    @foreach ($row['values'] as $value)
                                        <div @class([
                                            'break-words border-gray-100 px-3 pb-3 pt-1 text-sm sm:px-4 lg:border-l lg:py-3.5',
                                            'border-l' => ! $loop->first,
                                            'text-gray-300' => $value === '',
                                            'font-medium text-gray-900' => $value !== '' && $differs,
                                            'text-gray-700' => $value !== '' && ! $differs,
                                        ])>{{ $value !== '' ? $value : '—' }}</div>
                                    @endforeach
                                    @for ($i = count($row['values']); $i < $max; $i++)
                                        <div class="border-l border-gray-100"></div>
                                    @endfor
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('comparePage', () => ({
                onlyDiff: false,
                closed: [],
                stuck: false,
                init() {
                    if (! this.$refs.header) return;
                    // Show the compact header once the full one has scrolled up out of view.
                    new IntersectionObserver(([entry]) => {
                        this.stuck = ! entry.isIntersecting && entry.boundingClientRect.top < 0;
                    }).observe(this.$refs.header);
                },
                isOpen(group) {
                    return ! this.closed.includes(group);
                },
                toggle(group) {
                    this.closed = this.isOpen(group) ? [...this.closed, group] : this.closed.filter(g => g !== group);
                },
            }));
        });
    </script>
</x-app-layout>
