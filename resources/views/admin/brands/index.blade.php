<x-admin.layout title="Brands">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Manage the brands shown on products and used by the shop's brand filter.</p>
            <p class="mt-1 text-xs text-gray-400">{{ $total }} {{ Str::plural('brand', $total) }} · Sorted by display order, then name</p>
        </div>
        <a href="{{ route('admin.brands.create') }}"
           class="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
            <x-admin.icon name="plus" /> Add brand
        </a>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <x-admin.filter-bar :action="route('admin.brands.index')" placeholder="Search by name or slug...">
                <x-admin.filter-select name="status" placeholder="All statuses" :options="['active' => 'Visible', 'inactive' => 'Hidden']" />
            </x-admin.filter-bar>
            @if ($filtering)
                <p class="mt-3 text-sm text-gray-500">
                    Found <span class="font-medium text-gray-900">{{ $brands->total() }}</span> {{ Str::plural('brand', $brands->total()) }}
                    @if (filled(request('q'))) for “<span class="font-medium text-gray-900">{{ request('q') }}</span>”@endif
                </p>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Brand</th>
                        <th class="px-5 py-3">Slug</th>
                        <th class="px-5 py-3 text-center">Products</th>
                        <th class="px-5 py-3 text-center">Order</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="w-24 px-5 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($brands as $brand)
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($url = $brand->getFirstMediaUrl('logo'))
                                        <img src="{{ $url }}" alt="" class="h-10 w-10 shrink-0 rounded-md border border-gray-200 bg-white object-contain p-1">
                                    @else
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-indigo-50 text-base font-semibold text-indigo-600">
                                            {{ mb_strtoupper(mb_substr($brand->name, 0, 1)) }}
                                        </span>
                                    @endif
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.brands.edit', $brand) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $brand->name }}</a>
                                        @if ($description = $brand->getTranslation('description', 'vi', false))
                                            <p class="max-w-xs truncate text-xs text-gray-500">{{ $description }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3"><code class="text-xs text-gray-700">{{ $brand->slug }}</code></td>
                            <td class="px-5 py-3 text-center tabular-nums {{ $brand->products_count ? 'text-gray-900' : 'text-gray-400' }}">{{ $brand->products_count }}</td>
                            <td class="px-5 py-3 text-center tabular-nums text-gray-500">{{ $brand->sort_order }}</td>
                            <td class="px-5 py-3"><x-admin.status-badge :active="$brand->is_active" /></td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('admin.brands.edit', $brand) }}" title="Edit" class="rounded-md p-2 text-gray-400 hover:bg-indigo-50 hover:text-indigo-600">
                                        <x-admin.icon name="edit" />
                                    </a>
                                    @if ($brand->products_count)
                                        <span title="Cannot delete: this brand still has products" class="cursor-not-allowed rounded-md p-2 text-gray-200">
                                            <x-admin.icon name="trash" />
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('admin.brands.destroy', $brand) }}" onsubmit="return confirm('Delete brand “{{ $brand->name }}”?')">
                                            @csrf @method('DELETE')
                                            <button title="Delete" class="rounded-md p-2 text-gray-400 hover:bg-red-50 hover:text-red-600">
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
                                    <p class="text-sm text-gray-500">No brands match your search.</p>
                                    <a href="{{ route('admin.brands.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Clear filters</a>
                                @else
                                    <p class="text-sm text-gray-500">No brands yet.</p>
                                    <a href="{{ route('admin.brands.create') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Create the first brand</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($brands->hasPages())
            <div class="border-t border-gray-200 px-5 py-3">{{ $brands->links() }}</div>
        @endif
    </div>
</x-admin.layout>
