<x-app-layout :title="__('Genuine phones, laptops & accessories')">
    <div class="mx-auto max-w-7xl space-y-10 px-4 py-6 sm:px-6 lg:px-8">
        @if ($banners->isNotEmpty())
            <section class="grid gap-4 md:grid-cols-2">
                @foreach ($banners as $i => $banner)
                    @php $image = $banner->getFirstMediaUrl('image'); @endphp
                    <a href="{{ $banner->link ?: route('products.index') }}"
                       @class(['group relative block min-h-[11rem] overflow-hidden rounded-2xl p-8 text-white shadow-sm', 'bg-gradient-to-br from-indigo-600 to-purple-600' => $i % 2 === 0, 'bg-gradient-to-br from-gray-900 to-slate-700' => $i % 2 === 1])>
                        @if ($image)
                            <img src="{{ $image }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-40 transition group-hover:scale-105">
                        @endif
                        <div class="relative">
                            <h2 class="text-2xl font-bold sm:text-3xl">{{ $banner->title }}</h2>
                            @if ($banner->subtitle)
                                <p class="mt-2 max-w-md text-white/80">{{ $banner->subtitle }}</p>
                            @endif
                            <span class="mt-5 inline-flex items-center gap-1 rounded-full bg-white/15 px-4 py-1.5 text-sm font-medium backdrop-blur transition group-hover:bg-white/25">
                                {{ __('Shop now') }} <span aria-hidden="true">→</span>
                            </span>
                        </div>
                    </a>
                @endforeach
            </section>
        @endif

        {{-- Store promises --}}
        <section class="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            @foreach ([
                ['M9 12.75 11.25 15 15 9.75M21 12c0 4.97-4.03 9-9 9s-9-4.03-9-9 4.03-9 9-9 9 4.03 9 9Z', __('100% genuine products')],
                ['M9 12.75 11.25 15 15 9.75m-3-7.04A11.96 11.96 0 0 1 3.6 6 12 12 0 0 0 12 21.6 12 12 0 0 0 20.4 6a11.96 11.96 0 0 1-8.4-3.29Z', __('Official warranty')],
                ['M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.38A1.13 1.13 0 0 1 2.25 17.6V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.13c.62 0 1.13-.5 1.13-1.13v-5.25L19.5 7.5h-5.25v11.25', __('Nationwide delivery')],
                ['M16.02 9.35h4.99v-.01M2.99 19.64v-5h5m-5.67-4.63a8.25 8.25 0 0 1 13.8-3.7l3.18 3.18m-17.64 9.53 3.18-3.18a8.25 8.25 0 0 0 13.8-3.7', __('Easy returns')],
            ] as [$icon, $label])
                <div class="flex items-center gap-3 rounded-xl bg-white p-3 shadow-sm">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" /></svg>
                    </span>
                    <span class="font-medium text-gray-700">{{ $label }}</span>
                </div>
            @endforeach
        </section>

        @if ($categories->isNotEmpty())
            <section>
                <h2 class="mb-4 text-xl font-bold text-gray-900">{{ __('Categories') }}</h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($categories as $i => $category)
                        @php
                            $image = $category->getFirstMediaUrl('image');
                            $tone = ['bg-indigo-50 text-indigo-600', 'bg-rose-50 text-rose-600', 'bg-emerald-50 text-emerald-600', 'bg-amber-50 text-amber-600', 'bg-sky-50 text-sky-600', 'bg-violet-50 text-violet-600'][$i % 6];
                        @endphp
                        <a href="{{ route('categories.show', $category->slug) }}"
                           class="group flex flex-col items-center gap-3 rounded-xl border border-gray-200 bg-white p-4 text-center transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md">
                            @if ($image)
                                <img src="{{ $image }}" alt="" class="h-14 w-14 object-contain">
                            @else
                                <span class="flex h-14 w-14 items-center justify-center rounded-full text-xl font-bold {{ $tone }}">{{ mb_substr($category->name, 0, 1) }}</span>
                            @endif
                            <span class="text-sm font-semibold text-gray-800 group-hover:text-indigo-600">{{ $category->name }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @foreach ($sections as [$heading, $products, $sort])
            @continue($products->isEmpty())
            <section>
                <div class="mb-4 flex items-end justify-between gap-4">
                    <h2 class="text-xl font-bold text-gray-900">{{ $heading }}</h2>
                    <a href="{{ route('products.index', $sort === \App\Enums\ProductSort::default() ? [] : ['sort' => $sort->value]) }}"
                       class="shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-800">{{ __('View all') }} →</a>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($products as $product)
                        <x-shop.product-card :product="$product" />
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-app-layout>
