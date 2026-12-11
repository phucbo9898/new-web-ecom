<x-admin.layout title="Categories">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Manage the product category tree and the specs each category uses.</p>
            <p class="mt-1 text-xs text-gray-400">{{ $total }} {{ \Illuminate\Support\Str::plural('category', $total) }} · Sorted by display order</p>
        </div>
        <a href="{{ route('admin.categories.create') }}"
           class="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z"/></svg>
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
                                @if ($category->is_active)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">
                                        <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>Visible
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-50 px-2.5 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-500/20">
                                        <span class="h-1.5 w-1.5 rounded-full bg-gray-400"></span>Hidden
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('admin.categories.edit', $category) }}" title="Edit"
                                       class="rounded-md p-2 text-gray-400 hover:bg-indigo-50 hover:text-indigo-600">
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z"/><path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z"/></svg>
                                    </a>
                                    @if ($locked)
                                        <span title="Cannot delete: this category still has subcategories or products" class="cursor-not-allowed rounded-md p-2 text-gray-200">
                                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd"/></svg>
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('admin.categories.destroy', $category) }}"
                                              onsubmit="return confirm('Delete category “{{ $name }}”?')">
                                            @csrf @method('DELETE')
                                            <button title="Delete" class="rounded-md p-2 text-gray-400 hover:bg-red-50 hover:text-red-600">
                                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd"/></svg>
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
