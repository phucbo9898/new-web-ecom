{{--
    Product listing: all products, search results and category pages.
    Expects: $title, $products (paginator), $filters (ProductFilters), $brands, $specs, $categories,
    $category (nullable), $breadcrumbs, $formAction, $noindex; optional $metaTitle, $metaDescription, $alternateUrls.
--}}
@php
    use App\Enums\ProductSort;
    use App\Support\ProductFilters;

    $millions = fn (int $vnd) => rtrim(rtrim(number_format($vnd / 1_000_000, 1, ',', '.'), '0'), ',');
    $priceLabel = fn (?int $min, ?int $max) => match (true) {
        $min === null => __('Under :max million', ['max' => $millions($max)]),
        $max === null => __('Over :min million', ['min' => $millions($min)]),
        default => __(':min - :max million', ['min' => $millions($min), 'max' => $millions($max)]),
    };
    $url = fn (array $query) => $formAction.($query ? '?'.http_build_query($query) : '');
    $base = $filters->query();
    unset($base['price_min'], $base['price_max']);

    // Chips for the filters in use, each with a link that removes it.
    $chips = [];
    foreach ($brands->whereIn('slug', $filters->brands) as $brand) {
        $chips[] = [$brand->name, $filters->queryWithout('brand', $brand->slug)];
    }
    if ($filters->priceMin !== null || $filters->priceMax !== null) {
        $chips[] = [$priceLabel($filters->priceMin, $filters->priceMax), $filters->queryWithout('price')];
    }
    if ($filters->rating) {
        $chips[] = [__(':rating stars & up', ['rating' => $filters->rating]), $filters->queryWithout('rating')];
    }
    if ($filters->inStock) {
        $chips[] = [__('Available'), $filters->queryWithout('in_stock')];
    }
    foreach ($specs as $spec) {
        foreach ($spec->values->whereIn('id', $filters->specs[$spec->code] ?? []) as $value) {
            $chips[] = [$spec->name.': '.$value->value, $filters->queryWithout('spec.'.$spec->code, $value->id)];
        }
    }
@endphp

<x-app-layout :title="$metaTitle ?? $title" :meta-description="$metaDescription ?? null" :alternate-urls="$alternateUrls ?? null" :noindex="$noindex">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8" x-data="{ filtersOpen: false }">
        {{-- Breadcrumbs --}}
        <nav class="mb-4 text-sm text-gray-500" aria-label="{{ __('Breadcrumb') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-indigo-600">{{ __('Home') }}</a></li>
                @if ($category)
                    @foreach ($breadcrumbs as $crumb)
                        <li aria-hidden="true">›</li>
                        <li><a href="{{ route('categories.show', $crumb->slug) }}" class="hover:text-indigo-600">{{ $crumb->name }}</a></li>
                    @endforeach
                    <li aria-hidden="true">›</li>
                    <li class="font-medium text-gray-900" aria-current="page">{{ $category->name }}</li>
                @else
                    <li aria-hidden="true">›</li>
                    <li class="font-medium text-gray-900" aria-current="page">{{ $filters->q === '' ? __('All products') : __('Search') }}</li>
                @endif
            </ol>
        </nav>

        {{-- Heading --}}
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ $title }}</h1>
                <p class="mt-1 text-sm text-gray-500">{{ trans_choice(':count product|:count products', $products->total(), ['count' => number_format($products->total(), 0, ',', '.')]) }}</p>
            </div>
            <button type="button" @click="filtersOpen = ! filtersOpen"
                    class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 shadow-sm lg:hidden">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M3 5h18M6 12h12M10 19h4" /></svg>
                {{ __('Filters') }}
                @if ($chips)
                    <span class="rounded-full bg-indigo-600 px-1.5 text-xs text-white">{{ count($chips) }}</span>
                @endif
            </button>
        </div>

        {{-- Subcategories, or the categories the results belong to --}}
        @if ($categories->isNotEmpty())
            <div class="mb-5 flex flex-wrap gap-2">
                @foreach ($categories as $item)
                    <a href="{{ route('categories.show', $item->slug).($filters->q !== '' ? '?'.http_build_query(['q' => $filters->q]) : '') }}"
                       class="rounded-full border border-gray-200 bg-white px-4 py-1.5 text-sm font-medium text-gray-700 shadow-sm transition hover:border-indigo-300 hover:text-indigo-600">
                        {{ $item->name }}
                    </a>
                @endforeach
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
            {{-- Filters --}}
            <aside class="hidden lg:block" :class="{ '!block': filtersOpen }">
                <form method="GET" action="{{ $formAction }}" class="space-y-5 rounded-xl border border-gray-200 bg-white p-4"
                      x-data @change="if ($event.target.type !== 'number') $el.requestSubmit()"
                      @submit="$el.querySelectorAll('input').forEach(i => { if (i.value === '') i.disabled = true })">

                    @if ($brands->isNotEmpty())
                        <fieldset>
                            <legend class="mb-2 text-sm font-semibold text-gray-900">{{ __('Brand') }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($brands as $brand)
                                    <label class="cursor-pointer">
                                        <input type="checkbox" name="brand[]" value="{{ $brand->slug }}" class="peer sr-only" @checked(in_array($brand->slug, $filters->brands, true))>
                                        <span class="inline-block rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 transition hover:border-indigo-300 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-checked:font-medium peer-checked:text-indigo-700 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500">{{ $brand->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    <div class="border-t border-gray-100 pt-4"><fieldset>
                        <legend class="mb-2 text-sm font-semibold text-gray-900">{{ __('Price') }}</legend>
                        <div class="space-y-1">
                            @foreach (ProductFilters::PRICE_RANGES as [$min, $max])
                                @php $selected = $filters->priceMin === $min && $filters->priceMax === $max; @endphp
                                <a href="{{ $url($selected ? $base : array_filter([...$base, 'price_min' => $min, 'price_max' => $max], fn ($v) => $v !== null)) }}"
                                   @class(['flex items-center gap-2 rounded-md px-2 py-1 text-sm transition', 'bg-indigo-50 font-medium text-indigo-700' => $selected, 'text-gray-700 hover:bg-gray-50' => ! $selected])>
                                    <span @class(['h-3.5 w-3.5 rounded-full border', 'border-4 border-indigo-600' => $selected, 'border-gray-300' => ! $selected])></span>
                                    {{ $priceLabel($min, $max) }}
                                </a>
                            @endforeach
                        </div>
                        <div class="mt-3 flex items-center gap-2">
                            <input type="number" name="price_min" min="0" step="100000" value="{{ $filters->priceMin }}" placeholder="{{ __('From') }}"
                                   class="w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="{{ __('Minimum price') }}">
                            <span class="text-gray-400">–</span>
                            <input type="number" name="price_max" min="0" step="100000" value="{{ $filters->priceMax }}" placeholder="{{ __('To') }}"
                                   class="w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="{{ __('Maximum price') }}">
                        </div>
                    </fieldset></div>

                    @foreach ($specs as $spec)
                        <div class="border-t border-gray-100 pt-4"><fieldset>
                            <legend class="mb-2 text-sm font-semibold text-gray-900">{{ $spec->name }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($spec->values as $value)
                                    <label class="cursor-pointer">
                                        <input type="checkbox" name="spec[{{ $spec->code }}][]" value="{{ $value->id }}" class="peer sr-only" @checked(in_array($value->id, $filters->specs[$spec->code] ?? [], true))>
                                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 transition hover:border-indigo-300 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-checked:font-medium peer-checked:text-indigo-700 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500">
                                            @if ($value->color_hex)
                                                <span class="h-3.5 w-3.5 rounded-full border border-gray-300" style="background-color: {{ $value->color_hex }}"></span>
                                            @endif
                                            {{ $value->value }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset></div>
                    @endforeach

                    <div class="border-t border-gray-100 pt-4"><fieldset>
                        <legend class="mb-2 text-sm font-semibold text-gray-900">{{ __('Rating') }}</legend>
                        <div class="space-y-1">
                            @foreach ([5, 4, 3] as $stars)
                                <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1 text-sm text-gray-700 hover:bg-gray-50">
                                    <input type="radio" name="rating" value="{{ $stars }}" class="border-gray-300 text-indigo-600 focus:ring-indigo-500" @checked($filters->rating === $stars)>
                                    <span class="text-amber-400" aria-hidden="true">{{ str_repeat('★', $stars) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $stars) }}</span></span>
                                    {{ $stars === 5 ? __('5 stars') : __(':rating stars & up', ['rating' => $stars]) }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset></div>

                    <div class="border-t border-gray-100 pt-4">
                        <label class="flex cursor-pointer items-center gap-2 text-sm font-medium text-gray-900">
                            <input type="checkbox" name="in_stock" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" @checked($filters->inStock)>
                            {{ __('In stock only') }}
                        </label>
                    </div>

                    <div class="flex gap-2 border-t border-gray-100 pt-4">
                        @if ($filters->q !== '')
                            <input type="hidden" name="q" value="{{ $filters->q }}">
                        @endif
                        @if ($filters->sort !== ProductSort::default())
                            <input type="hidden" name="sort" value="{{ $filters->sort->value }}">
                        @endif
                        <button type="submit" class="flex-1 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">{{ __('Apply') }}</button>
                        @if ($chips)
                            <a href="{{ $url($filters->queryWithoutFilters()) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Clear') }}</a>
                        @endif
                    </div>
                </form>
            </aside>

            <section class="min-w-0">
                {{-- Sort --}}
                <div class="mb-4 flex items-center gap-2 overflow-x-auto pb-1">
                    <span class="shrink-0 text-sm text-gray-500">{{ __('Sort by') }}:</span>
                    @foreach (ProductSort::cases() as $sort)
                        @php $query = $filters->query(); unset($query['sort']); if ($sort !== ProductSort::default()) $query['sort'] = $sort->value; @endphp
                        <a href="{{ $url($query) }}" @if ($filters->sort === $sort) aria-current="true" @endif
                           @class(['shrink-0 rounded-full px-3 py-1.5 text-sm transition', 'bg-indigo-600 font-medium text-white shadow-sm' => $filters->sort === $sort, 'border border-gray-200 bg-white text-gray-700 hover:border-indigo-300 hover:text-indigo-600' => $filters->sort !== $sort])>
                            {{ $sort->label() }}
                        </a>
                    @endforeach
                </div>

                {{-- Filters in use --}}
                @if ($chips)
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        @foreach ($chips as [$label, $query])
                            <a href="{{ $url($query) }}" class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-3 py-1 text-sm text-indigo-700 hover:bg-indigo-100"
                               title="{{ __('Remove filter') }}">
                                {{ $label }} <span aria-hidden="true">×</span>
                            </a>
                        @endforeach
                        <a href="{{ $url($filters->queryWithoutFilters()) }}" class="text-sm font-medium text-gray-500 underline hover:text-gray-700">{{ __('Clear all') }}</a>
                    </div>
                @endif

                @if ($products->isEmpty())
                    <div class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center">
                        <svg class="mx-auto h-12 w-12 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3.5-3.5" /></svg>
                        <p class="mt-4 font-semibold text-gray-900">{{ __('No products found') }}</p>
                        <p class="mt-1 text-sm text-gray-500">{{ __('Try other keywords or remove some filters.') }}</p>
                        <a href="{{ route('products.index') }}" class="mt-5 inline-block rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">{{ __('View all products') }}</a>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-4">
                        @foreach ($products as $product)
                            <x-shop.product-card :product="$product" />
                        @endforeach
                    </div>

                    <div class="mt-8">
                        {{ $products->links() }}
                    </div>
                @endif

                @if ($category?->description)
                    <div class="mt-10 whitespace-pre-line rounded-xl bg-white p-6 text-sm text-gray-600">
                        {{ $category->description }}
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
