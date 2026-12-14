{{--
    Product page. Expects (from ProductDetailService): $product, $breadcrumbs, $images, $variants, $selectedVariant,
    $optionGroups, $specs, $description (sanitized HTML), $reviews (paginator), $ratingAverage, $ratingCount,
    $ratingBreakdown, $related; and $alternateUrls.
--}}
@php
    $discount = fn ($v) => $v->compare_at_price > $v->price ? (int) round(100 - $v->price * 100 / $v->compare_at_price) : 0;
    $variantData = $variants->map(fn ($v) => [
        'id' => $v->id,
        'sku' => $v->sku,
        'price' => format_vnd($v->price),
        'compare' => $v->compare_at_price > $v->price ? format_vnd($v->compare_at_price) : null,
        'discount' => $discount($v),
        'stock' => $v->stock,
        'options' => (object) $v->options->mapWithKeys(fn ($o) => [$o->attribute_id => $o->id])->all(),
    ])->values();
    $selectedOptions = $selectedVariant->options->mapWithKeys(fn ($o) => [$o->attribute_id => $o->id]);
    $imageData = $images->map(fn ($m) => ['url' => $m->getUrl(), 'thumb' => $m->getUrl('thumb')])->values();
    $star = 'M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.07 3.29a1 1 0 00.95.69h3.46c.97 0 1.37 1.24.59 1.81l-2.8 2.03a1 1 0 00-.36 1.12l1.07 3.29c.3.92-.75 1.69-1.54 1.12l-2.8-2.03a1 1 0 00-1.17 0l-2.8 2.03c-.78.57-1.83-.2-1.53-1.12l1.07-3.29a1 1 0 00-.36-1.12L2.98 8.72c-.78-.57-.38-1.81.59-1.81h3.46a1 1 0 00.95-.69l1.07-3.29z';
@endphp

<x-app-layout :title="$product->meta_title ?: $product->name" :meta-description="$product->meta_description ?: $product->short_description" :alternate-urls="$alternateUrls">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        {{-- Breadcrumbs --}}
        <nav class="mb-4 text-sm text-gray-500" aria-label="{{ __('Breadcrumb') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-indigo-600">{{ __('Home') }}</a></li>
                @foreach ($breadcrumbs as $crumb)
                    <li aria-hidden="true">›</li>
                    <li><a href="{{ route('categories.show', $crumb->slug) }}" class="hover:text-indigo-600">{{ $crumb->name }}</a></li>
                @endforeach
                <li aria-hidden="true">›</li>
                <li class="line-clamp-1 font-medium text-gray-900" aria-current="page">{{ $product->name }}</li>
            </ol>
        </nav>

        <div class="grid gap-6 rounded-2xl bg-white p-4 shadow-sm sm:p-6 lg:grid-cols-2 lg:gap-10"
             x-data="productPage(@js($variantData), @js($selectedVariant->id), @js((object) $selectedOptions->all()))">

            {{-- Gallery --}}
            <div x-data="{ images: @js($imageData), active: 0 }">
                <div class="relative flex aspect-square items-center justify-center overflow-hidden rounded-xl bg-gray-50">
                    @if ($images->isNotEmpty())
                        <img src="{{ $images->first()->getUrl() }}" :src="images[active].url" alt="{{ $product->name }}" class="h-full w-full object-contain" data-main-image>
                        @if ($images->count() > 1)
                            <button type="button" @click="active = (active - 1 + images.length) % images.length" aria-label="{{ __('Previous image') }}"
                                    class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 text-gray-700 shadow hover:bg-white">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
                            </button>
                            <button type="button" @click="active = (active + 1) % images.length" aria-label="{{ __('Next image') }}"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 text-gray-700 shadow hover:bg-white">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                            </button>
                        @endif
                    @else
                        <svg class="h-32 w-32 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                            <rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" />
                        </svg>
                    @endif
                    <span x-show="current.discount > 0" @if (! $discount($selectedVariant)) x-cloak @endif
                          class="absolute left-3 top-3 rounded-md bg-red-600 px-2 py-1 text-sm font-semibold text-white">-<span x-text="current.discount">{{ $discount($selectedVariant) }}</span>%</span>
                </div>
                @if ($images->count() > 1)
                    <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                        @foreach ($images as $i => $image)
                            <button type="button" @click="active = {{ $i }}" aria-label="{{ __('Image :number', ['number' => $i + 1]) }}"
                                    class="h-16 w-16 shrink-0 overflow-hidden rounded-lg border-2 bg-gray-50 p-1 transition sm:h-20 sm:w-20"
                                    :class="active === {{ $i }} ? 'border-indigo-600' : 'border-transparent hover:border-gray-300'">
                                <img src="{{ $image->getUrl('thumb') }}" alt="" class="h-full w-full object-contain" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Buy box --}}
            <div class="flex flex-col">
                @if ($product->brand)
                    <p class="text-sm font-medium uppercase tracking-wide text-indigo-600">{{ $product->brand->name }}</p>
                @endif
                <h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">{{ $product->name }}</h1>

                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500">
                    @if ($ratingCount)
                        <a href="#reviews" class="flex items-center gap-1 hover:text-indigo-600">
                            <svg class="h-4 w-4 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="{{ $star }}" /></svg>
                            <span class="font-semibold text-gray-800">{{ $ratingAverage }}</span>
                            <span>({{ trans_choice(':count review|:count reviews', $ratingCount, ['count' => $ratingCount]) }})</span>
                        </a>
                    @endif
                    <span>{{ __('SKU') }}: <span class="font-medium text-gray-700" x-text="current.sku" data-sku>{{ $selectedVariant->sku }}</span></span>
                </div>

                @if ($product->short_description)
                    <p class="mt-3 text-gray-600">{{ $product->short_description }}</p>
                @endif

                {{-- Price --}}
                <div class="mt-5 rounded-xl bg-gray-50 px-4 py-3">
                    <div class="flex flex-wrap items-baseline gap-x-3">
                        <span class="text-3xl font-bold text-red-600" x-text="current.price" data-price>{{ format_vnd($selectedVariant->price) }}</span>
                        <span class="text-lg text-gray-400 line-through" x-show="current.compare" x-text="current.compare" @if (! $discount($selectedVariant)) x-cloak @endif>{{ $discount($selectedVariant) ? format_vnd($selectedVariant->compare_at_price) : '' }}</span>
                    </div>
                </div>

                {{-- Variant options --}}
                @foreach ($optionGroups as $group)
                    @php $attribute = $group['attribute']; @endphp
                    <fieldset class="mt-5">
                        <legend class="mb-2 text-sm font-semibold text-gray-900">
                            {{ $attribute->name }}:
                            <span class="font-normal text-gray-600" x-text="optionName({{ $attribute->id }})">{{ $selectedVariant->options->firstWhere('attribute_id', $attribute->id)?->value }}</span>
                        </legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($group['values'] as $value)
                                <button type="button" data-option="{{ $value->id }}" data-name="{{ $value->value }}"
                                        @click="pick({{ $attribute->id }}, {{ $value->id }})"
                                        :aria-pressed="selected[{{ $attribute->id }}] === {{ $value->id }}"
                                        :class="{
                                            'border-indigo-600 bg-indigo-50 text-indigo-700 ring-1 ring-indigo-600': selected[{{ $attribute->id }}] === {{ $value->id }},
                                            'border-gray-200 text-gray-700 hover:border-indigo-300': selected[{{ $attribute->id }}] !== {{ $value->id }},
                                            'border-dashed opacity-60': ! isAvailable({{ $attribute->id }}, {{ $value->id }}),
                                        }"
                                        @class([
                                            'inline-flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-medium transition',
                                            'border-indigo-600 bg-indigo-50 text-indigo-700 ring-1 ring-indigo-600' => ($selectedOptions[$attribute->id] ?? null) === $value->id,
                                            'border-gray-200 text-gray-700' => ($selectedOptions[$attribute->id] ?? null) !== $value->id,
                                        ])>
                                    @if ($value->color_hex)
                                        <span class="h-4 w-4 rounded-full border border-gray-300" style="background-color: {{ $value->color_hex }}"></span>
                                    @endif
                                    {{ $value->value }}
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach

                {{-- Stock & buy --}}
                <div class="mt-6">
                    <p class="flex items-center gap-2 text-sm font-medium" data-stock>
                        <span x-show="current.stock > 0" @if (! $selectedVariant->isInStock()) x-cloak @endif class="flex items-center gap-2 text-green-700">
                            <span class="h-2 w-2 rounded-full bg-green-500"></span>{{ __('In stock') }}
                        </span>
                        <span x-show="current.stock <= 0" @if ($selectedVariant->isInStock()) x-cloak @endif class="flex items-center gap-2 text-red-600">
                            <span class="h-2 w-2 rounded-full bg-red-500"></span>{{ __('Out of stock') }}
                        </span>
                    </p>

                    {{-- Add to cart: fetch to $store.cart; "Buy now" posts the form and goes to the cart. --}}
                    <form method="POST" action="{{ route('cart.store') }}" id="add-to-cart-form" data-add-to-cart-form
                          @submit="if ($event.submitter?.name !== 'buy_now') { $event.preventDefault(); $store.cart.add($el) }">
                        @csrf
                        <input type="hidden" name="variant_id" value="{{ $selectedVariant->id }}" :value="current.id">
                    </form>

                    <div class="mt-3 flex flex-col gap-3" x-data="{ qty: 1, max: () => Math.max(1, Math.min(current.stock, {{ \App\Services\CartService::MAX_PER_ITEM }})) }"
                         x-effect="if (qty > max()) qty = max()">
                        <div class="flex items-center gap-3" x-show="current.stock > 0" @unless ($selectedVariant->isInStock()) x-cloak @endunless>
                            <label for="buy-quantity" class="text-sm font-semibold text-gray-900">{{ __('Quantity') }}</label>
                            <div class="inline-flex items-center rounded-lg border border-gray-300">
                                <button type="button" @click="qty = Math.max(1, qty - 1)" :disabled="qty <= 1" aria-label="{{ __('Decrease quantity') }}"
                                        class="px-3 py-2 text-gray-600 hover:text-indigo-600 disabled:opacity-40">−</button>
                                <input id="buy-quantity" type="number" name="quantity" form="add-to-cart-form" min="1" :max="max()" value="1" x-model.number="qty"
                                       @change="qty = Math.min(Math.max(1, parseInt(qty) || 1), max())"
                                       class="w-14 border-0 p-0 text-center text-sm font-semibold focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                <button type="button" @click="qty = Math.min(max(), qty + 1)" :disabled="qty >= max()" aria-label="{{ __('Increase quantity') }}"
                                        class="px-3 py-2 text-gray-600 hover:text-indigo-600 disabled:opacity-40">+</button>
                            </div>
                        </div>

                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <button type="submit" form="add-to-cart-form" name="buy_now" value="1" data-buy-now
                                    x-show="current.stock > 0" @unless ($selectedVariant->isInStock()) x-cloak @endunless :disabled="$store.cart.busy"
                                    class="flex w-full flex-col items-center justify-center rounded-xl bg-red-600 px-6 py-2.5 font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-60 sm:w-auto sm:min-w-[12rem]">
                                <span class="text-base">{{ __('Buy now') }}</span>
                                <span class="text-xs font-normal text-red-100">{{ __('Checkout right away') }}</span>
                            </button>
                            <button type="submit" form="add-to-cart-form" data-add-to-cart @disabled(! $selectedVariant->isInStock())
                                    :disabled="current.stock <= 0 || $store.cart.busy"
                                    class="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-red-600 bg-white px-6 py-3 text-base font-semibold text-red-600 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:border-gray-300 disabled:bg-gray-100 disabled:text-gray-500 sm:w-auto">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0z" /></svg>
                                <span x-text="current.stock > 0 ? @js(__('Add to cart')) : @js(__('Out of stock'))">{{ $selectedVariant->isInStock() ? __('Add to cart') : __('Out of stock') }}</span>
                            </button>

                            <x-shop.compare-button :product="$product" variant="page" />
                        </div>
                    </div>
                </div>

                <ul class="mt-6 grid gap-3 border-t border-gray-100 pt-5 text-sm text-gray-600 sm:grid-cols-2">
                    @if ($product->warranty_months)
                        <li class="flex items-center gap-2">
                            <svg class="h-5 w-5 shrink-0 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.6-4A12 12 0 0 1 12 3a12 12 0 0 1-8.6 3A12 12 0 0 0 12 21a12 12 0 0 0 8.6-15z" /></svg>
                            {{ __(':count-month warranty', ['count' => $product->warranty_months]) }}
                        </li>
                    @endif
                    <li class="flex items-center gap-2">
                        <svg class="h-5 w-5 shrink-0 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                        {{ __('Genuine product') }}
                    </li>
                    @if ($product->track_serial)
                        <li class="flex items-center gap-2">
                            <svg class="h-5 w-5 shrink-0 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M4 6v12M8 6v12M11 6v12M15 6v12M18 6v12M21 6v12" /></svg>
                            <a href="{{ route('warranty') }}" class="hover:text-indigo-600 hover:underline">{{ __('Warranty tracked by IMEI/serial') }}</a>
                        </li>
                    @endif
                </ul>
            </div>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_24rem]">
            {{-- Description --}}
            <section class="rounded-2xl bg-white p-4 shadow-sm sm:p-6" aria-labelledby="description-heading">
                <h2 id="description-heading" class="mb-4 text-lg font-bold text-gray-900">{{ __('Product description') }}</h2>
                @if ($description !== '')
                    <div class="rich-text" data-description>{!! $description !!}</div>
                @else
                    <p class="text-sm text-gray-500">{{ __('No description yet.') }}</p>
                @endif
            </section>

            {{-- Specs --}}
            <section class="h-fit rounded-2xl bg-white p-4 shadow-sm sm:p-6" aria-labelledby="specs-heading">
                <h2 id="specs-heading" class="mb-4 text-lg font-bold text-gray-900">{{ __('Specifications') }}</h2>
                @if ($specs)
                    <table class="w-full overflow-hidden rounded-lg text-sm" data-specs>
                        <tbody>
                            @foreach ($specs as [$name, $value])
                                <tr class="odd:bg-gray-50">
                                    <th scope="row" class="w-2/5 px-3 py-2.5 text-left font-medium text-gray-500">{{ $name }}</th>
                                    <td class="px-3 py-2.5 text-gray-900">{{ $value }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="text-sm text-gray-500">{{ __('No specifications yet.') }}</p>
                @endif
            </section>
        </div>

        {{-- Reviews --}}
        <section id="reviews" class="mt-6 scroll-mt-20 rounded-2xl bg-white p-4 shadow-sm sm:p-6" aria-labelledby="reviews-heading">
            <h2 id="reviews-heading" class="mb-4 text-lg font-bold text-gray-900">{{ __('Customer reviews') }}</h2>
            @if ($ratingCount)
                <div class="grid gap-6 md:grid-cols-[14rem_1fr]">
                    <div class="flex flex-col items-center justify-center rounded-xl bg-gray-50 p-5 text-center">
                        <p class="text-4xl font-bold text-gray-900" data-rating-average>{{ $ratingAverage }}<span class="text-lg font-medium text-gray-400">/5</span></p>
                        <p class="mt-1 text-amber-400" aria-hidden="true">{{ str_repeat('★', (int) round($ratingAverage)) }}<span class="text-gray-300">{{ str_repeat('★', 5 - (int) round($ratingAverage)) }}</span></p>
                        <p class="mt-1 text-sm text-gray-500">{{ trans_choice(':count review|:count reviews', $ratingCount, ['count' => $ratingCount]) }}</p>
                    </div>
                    <ul class="space-y-2 self-center">
                        @foreach ($ratingBreakdown as $stars => $count)
                            <li class="flex items-center gap-3 text-sm" data-breakdown="{{ $stars }}">
                                <span class="w-10 shrink-0 text-gray-600">{{ $stars }} ★</span>
                                <span class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100">
                                    <span class="block h-full rounded-full bg-amber-400" style="width: {{ round($count * 100 / $ratingCount) }}%"></span>
                                </span>
                                <span class="w-8 shrink-0 text-right text-gray-500">{{ $count }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <ul class="mt-6 divide-y divide-gray-100 border-t border-gray-100">
                    @foreach ($reviews as $review)
                        <li class="py-4" data-review="{{ $review->id }}">
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-indigo-100 text-sm font-semibold text-indigo-700">{{ mb_strtoupper(mb_substr($review->user?->name ?? '?', 0, 1)) }}</span>
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">{{ $review->user?->name ?? __('Customer') }}</p>
                                    <p class="text-xs text-gray-500">
                                        <span class="text-amber-400" aria-label="{{ __(':rating out of 5', ['rating' => $review->rating]) }}">{{ str_repeat('★', $review->rating) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                                        · {{ $review->created_at->translatedFormat('d/m/Y') }}
                                    </p>
                                </div>
                            </div>
                            @if ($review->content)
                                <p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $review->content }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $reviews->links() }}</div>
            @else
                <p class="text-sm text-gray-500">{{ __('No reviews yet. Reviews come from customers who bought this product.') }}</p>
            @endif
        </section>

        {{-- Related products --}}
        @if ($related->isNotEmpty())
            <section class="mt-8" aria-labelledby="related-heading">
                <div class="mb-4 flex items-end justify-between gap-3">
                    <h2 id="related-heading" class="text-xl font-bold text-gray-900">{{ __('Related products') }}</h2>
                    <a href="{{ route('categories.show', $product->category->slug) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">{{ __('View all') }} →</a>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($related as $item)
                        <x-shop.product-card :product="$item" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    <script>
        // Variant picker: each option button selects a value; the variant matching every selected value becomes current.
        function productPage(variants, currentId, selected) {
            return {
                variants,
                selected: { ...selected },
                current: variants.find(v => v.id === currentId) ?? variants[0],
                names: {},
                init() {
                    this.$root.querySelectorAll('[data-option]').forEach(el => this.names[el.dataset.option] = el.dataset.name);
                },
                matches(variant, wanted) {
                    return Object.entries(wanted).every(([attr, value]) => variant.options[attr] === value);
                },
                pick(attr, value) {
                    const wanted = { ...this.selected, [attr]: value };
                    const variant = this.variants.find(v => this.matches(v, wanted))
                        ?? this.variants.find(v => v.options[attr] === value);
                    if (! variant) return;
                    this.current = variant;
                    this.selected = { ...variant.options };
                    const url = new URL(window.location);
                    url.searchParams.set('variant', variant.id);
                    history.replaceState(null, '', url);
                },
                isAvailable(attr, value) {
                    return this.variants.some(v => this.matches(v, { ...this.selected, [attr]: value }));
                },
                optionName(attr) {
                    return this.names[this.selected[attr]] ?? '';
                },
            };
        }
    </script>
</x-app-layout>
