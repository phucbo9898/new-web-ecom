<x-admin.layout title="Categories">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Manage the product category tree and the specs each category uses.</p>
            <p class="mt-1 text-xs text-gray-400">{{ $total }} {{ \Illuminate\Support\Str::plural('category', $total) }} · Sorted by display order</p>
        </div>
        <a href="{{ route('admin.categories.create') }}"
           class="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
            <x-admin.icon name="plus" />
            Add category
        </a>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <x-admin.filter-bar :action="route('admin.categories.index')" placeholder="Search by name or slug (vi/en)...">
                <x-admin.filter-select name="status" placeholder="All statuses" :options="['active' => 'Visible', 'inactive' => 'Hidden']" />
            </x-admin.filter-bar>
            @if ($filtering)
                <p class="mt-3 text-sm text-gray-500">
                    Found <span class="font-medium text-gray-900">{{ count($categories) }}</span> {{ \Illuminate\Support\Str::plural('category', count($categories)) }}
                    @if (filled(request('q'))) for “<span class="font-medium text-gray-900">{{ request('q') }}</span>”@endif
                </p>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Category</th>
                        <th class="px-5 py-3">Slug</th>
                        <th class="px-5 py-3 text-center">Products</th>
                        <th class="px-5 py-3 text-center">Specs</th>
                        <th class="px-5 py-3 text-center">Order</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="w-24 px-5 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($categories as $category)
                        @php
                            $name = $category->getTranslation('name', 'vi');
                            $nameEn = $category->getTranslation('name', 'en', false);
                            $locked = $category->children_count > 0 || $category->products_count > 0;
                        @endphp
                        <tr @class(['group hover:bg-gray-50', 'bg-gray-50/40' => $category->depth > 0])>
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3" style="padding-left: {{ $category->depth * 2 }}rem">
                                    @if ($category->depth)
                                        <span class="-ml-5 h-4 w-3 shrink-0 -translate-y-1.5 rounded-bl border-b-2 border-l-2 border-gray-200"></span>
                                    @endif
                                    @if ($url = $category->getFirstMediaUrl('image'))
                                        <img src="{{ $url }}" alt="" class="h-10 w-10 shrink-0 rounded-md border border-gray-200 object-cover">
                                    @else
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-indigo-50 text-base font-semibold text-indigo-600">
                                            {{ $category->icon ?: mb_strtoupper(mb_substr($name, 0, 1)) }}
                                        </span>
                                    @endif
                                    <div class="min-w-0">
                                        @if (! empty($category->path))
                                            <p class="truncate text-xs text-gray-400">{{ implode(' › ', $category->path) }} ›</p>
                                        @endif
                                        <a href="{{ route('admin.categories.edit', $category) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $name }}</a>
                                        <p class="truncate text-xs {{ $nameEn ? 'text-gray-500' : 'italic text-amber-600' }}">{{ $nameEn ?: 'No English name yet' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <div class="space-y-1">
                                    @foreach (['vi', 'en'] as $locale)
                                        <div class="flex items-center gap-1.5 text-xs">
                                            <span class="w-6 rounded bg-gray-100 py-0.5 text-center text-[10px] font-semibold uppercase text-gray-500">{{ $locale }}</span>
                                            <code class="text-gray-700">/{{ $category->getTranslation('slug', $locale) }}</code>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-5 py-3 text-center tabular-nums {{ $category->products_count ? 'text-gray-900' : 'text-gray-400' }}">{{ $category->products_count }}</td>
                            <td class="px-5 py-3 text-center tabular-nums {{ $category->specs_count ? 'text-gray-900' : 'text-gray-400' }}">{{ $category->specs_count }}</td>
                            <td class="px-5 py-3 text-center tabular-nums text-gray-500">{{ $category->sort_order }}</td>
                            <td class="px-5 py-3">
                                <x-admin.status-badge :active="$category->is_active" />
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('admin.categories.edit', $category) }}" title="Edit"
                                       class="rounded-md p-2 text-gray-400 hover:bg-indigo-50 hover:text-indigo-600">
                                        <x-admin.icon name="edit" />
                                    </a>
                                    @if ($locked)
                                        <span title="Cannot delete: this category still has subcategories or products" class="cursor-not-allowed rounded-md p-2 text-gray-200">
                                            <x-admin.icon name="trash" />
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('admin.categories.destroy', $category) }}"
                                              onsubmit="return confirm('Delete category “{{ $name }}”?')">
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
                            <td colspan="7" class="px-5 py-12 text-center">
                                @if ($filtering)
                                    <p class="text-sm text-gray-500">No categories match your search.</p>
                                    <a href="{{ route('admin.categories.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Clear filters</a>
                                @else
                                    <p class="text-sm text-gray-500">No categories yet.</p>
                                    <a href="{{ route('admin.categories.create') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Create the first category</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-admin.layout>
