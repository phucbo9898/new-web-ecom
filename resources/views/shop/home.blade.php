<x-app-layout :title="__('Genuine phones, laptops & accessories')">
    <div class="mx-auto max-w-7xl space-y-10 px-4 py-8 sm:px-6 lg:px-8">
        @if ($banners->isNotEmpty())
            <section class="grid gap-4 md:grid-cols-2">
                @foreach ($banners as $banner)
                    <a href="{{ $banner->link ?: route('home') }}" class="block rounded-xl bg-gradient-to-r from-indigo-600 to-purple-600 p-8 text-white">
                        <h2 class="text-2xl font-bold">{{ $banner->title }}</h2>
                        @if ($banner->subtitle)
                            <p class="mt-2 text-indigo-100">{{ $banner->subtitle }}</p>
                        @endif
                    </a>
                @endforeach
            </section>
        @endif

        <section>
            <h2 class="mb-4 text-xl font-semibold">{{ __('Categories') }}</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($categories as $category)
                    <div class="rounded-lg border bg-white p-4 text-center font-medium">{{ $category->name }}</div>
                @endforeach
            </div>
        </section>

        @foreach ([__('Featured products') => $featured, __('Best sellers') => $bestSellers] as $heading => $products)
            <section>
                <h2 class="mb-4 text-xl font-semibold">{{ $heading }}</h2>
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($products as $product)
                        <x-shop.product-card :product="$product" />
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-app-layout>
