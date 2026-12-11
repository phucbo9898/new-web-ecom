@php use App\Enums\ProductStatus; @endphp
<x-admin.layout title="Products">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Products with their variants, specs and images. Customers buy variants.</p>
            <p class="mt-1 text-xs text-gray-400">{{ $total }} {{ Str::plural('product', $total) }} · Newest first</p>
        </div>
        <a href="{{ route('admin.products.create') }}"
           class="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
            <x-admin.icon name="plus" /> Add product
        </a>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <x-admin.filter-bar :action="route('admin.products.index')" placeholder="Search by name, slug or SKU...">
                <select name="category" onchange="this.form.requestSubmit()" aria-label="Category"
                        class="rounded-md border-gray-300 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>
                            {{ str_repeat('— ', $category->depth) }}{{ $category->getTranslation('name', 'vi') }}
                        </option>
                    @endforeach
                </select>
                <x-admin.filter-select name="brand" placeholder="All brands" :options="$brands" />
                <x-admin.filter-select name="status" placeholder="All statuses" :options="ProductStatus::options() + ['trashed' => 'Trash']" />
                <x-admin.filter-select name="stock" placeholder="Any stock" :options="['out' => 'Out of stock']" />
            </x-admin.filter-bar>
            @if ($filtering)
                <p class="mt-3 text-sm text-gray-500">
                    Found <span class="font-medium text-gray-900">{{ $products->total() }}</span> {{ Str::plural('product', $products->total()) }}
                    @if ($trashed) in the trash @endif
                    @if (filled(request('q'))) for “<span class="font-medium text-gray-900">{{ request('q') }}</span>”@endif
                </p>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Product</th>
                        <th class="px-5 py-3">Category</th>
                        <th class="px-5 py-3 text-right">Price</th>
                        <th class="px-5 py-3 text-center">Stock</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="w-24 px-5 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($products as $product)
                        @php
                            $name = $product->getTranslation('name', 'vi');
                            $stock = (int) $product->variants_sum_stock;
                            $statusColors = ['active' => 'bg-green-50 text-green-700 ring-green-600/20', 'draft' => 'bg-amber-50 text-amber-700 ring-amber-600/20', 'inactive' => 'bg-gray-50 text-gray-600 ring-gray-500/20'];
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($url = $product->getFirstMediaUrl('images', 'thumb'))
                                        <img src="{{ $url }}" alt="" class="h-12 w-12 shrink-0 rounded-md border border-gray-200 bg-white object-contain">
                                    @else
                                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md bg-gray-100 text-xs text-gray-400">No image</span>
                                    @endif
                                    <div class="min-w-0">
                                        @if ($trashed)
                                            <p class="font-medium text-gray-500">{{ $name }}</p>
                                        @else
                                            <a href="{{ route('admin.products.edit', $product) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $name }}</a>
                                        @endif
                                        <p class="text-xs text-gray-500">
                                            {{ $product->brand?->name ?? 'No brand' }} · {{ $product->variants_count }} {{ Str::plural('variant', $product->variants_count) }}
                                            @if ($product->is_featured) · <span class="text-amber-600">★ Featured</span> @endif
                                            @if ($product->track_serial) · <span class="text-gray-400">IMEI</span> @endif
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-700">{{ $product->category->getTranslation('name', 'vi') }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">
                                @if ($product->variants_min_price === null)
                                    <span class="text-gray-400">—</span>
                                @elseif ($product->variants_min_price == $product->variants_max_price)
                                    {{ format_vnd($product->variants_min_price) }}
                                @else
                                    {{ format_vnd($product->variants_min_price) }}<span class="text-gray-400"> – </span>{{ format_vnd($product->variants_max_price) }}
                                @endif
                            </td>
                            <td class="px-5 py-3 text-center tabular-nums">
                                <span @class(['font-medium text-red-600' => $stock === 0, 'text-gray-900' => $stock > 0])>{{ $stock }}</span>
                            </td>
                            <td class="px-5 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $statusColors[$product->status->value] }}">{{ $product->status->label() }}</span>
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    @if ($trashed)
                                        <form method="POST" action="{{ route('admin.products.restore', $product->id) }}">
                                            @csrf
                                            <button class="rounded-md px-3 py-1.5 text-sm font-medium text-indigo-600 hover:bg-indigo-50">Restore</button>
                                        </form>
                                    @else
                                        <a href="{{ route('admin.products.edit', $product) }}" title="Edit" class="rounded-md p-2 text-gray-400 hover:bg-indigo-50 hover:text-indigo-600">
                                            <x-admin.icon name="edit" />
                                        </a>
                                        <form method="POST" action="{{ route('admin.products.destroy', $product) }}" onsubmit="return confirm(@js("Move “{$name}” to the trash?"))">
                                            @csrf @method('DELETE')
                                            <button title="Move to trash" class="rounded-md p-2 text-gray-400 hover:bg-red-50 hover:text-red-600">
                                                <x-admin.icon name="trash" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">
                                @if ($filtering)
                                    <p class="text-sm text-gray-500">{{ $trashed && ! filled(request('q')) ? 'The trash is empty.' : 'No products match your search.' }}</p>
                                    <a href="{{ route('admin.products.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Clear filters</a>
                                @else
                                    <p class="text-sm text-gray-500">No products yet.</p>
                                    <a href="{{ route('admin.products.create') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Create the first product</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($products->hasPages())
            <div class="border-t border-gray-200 px-5 py-3">{{ $products->links() }}</div>
        @endif
    </div>
</x-admin.layout>
