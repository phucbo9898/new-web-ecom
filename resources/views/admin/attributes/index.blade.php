@php use App\Enums\AttributeType; @endphp
<x-admin.layout title="Specifications">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Spec definitions (RAM, storage, color...) used by product forms, variants, shop filters and the compare page.</p>
            <p class="mt-1 text-xs text-gray-400">{{ $total }} {{ Str::plural('spec', $total) }} · Sorted by display order</p>
        </div>
        <a href="{{ route('admin.attributes.create') }}"
           class="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">
            <x-admin.icon name="plus" /> Add spec
        </a>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <x-admin.filter-bar :action="route('admin.attributes.index')" placeholder="Search by name or code...">
                <x-admin.filter-select name="type" placeholder="All types" :options="AttributeType::options()" />
                <x-admin.filter-select name="filterable" placeholder="Filter: any" :options="['yes' => 'Used as filter', 'no' => 'Not a filter']" />
            </x-admin.filter-bar>
            @if ($filtering)
                <p class="mt-3 text-sm text-gray-500">
                    Found <span class="font-medium text-gray-900">{{ $specs->total() }}</span> {{ Str::plural('spec', $specs->total()) }}
                    @if (filled(request('q'))) for “<span class="font-medium text-gray-900">{{ request('q') }}</span>”@endif
                </p>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Spec</th>
                        <th class="px-5 py-3">Type</th>
                        <th class="px-5 py-3">Options</th>
                        <th class="px-5 py-3 text-center">Categories</th>
                        <th class="px-5 py-3 text-center">Products</th>
                        <th class="px-5 py-3 text-center">Filter</th>
                        <th class="px-5 py-3 text-center">Order</th>
                        <th class="w-24 px-5 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($specs as $attribute)
                        @php
                            $name = $attribute->getTranslation('name', 'vi');
                            $nameEn = $attribute->getTranslation('name', 'en', false);
                            $products = $productCounts[$attribute->id] ?? 0;
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <a href="{{ route('admin.attributes.edit', $attribute) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $name }}</a>
                                <p class="text-xs {{ $nameEn ? 'text-gray-500' : 'italic text-amber-600' }}">{{ $nameEn ?: 'No English name yet' }}</p>
                                <code class="text-[11px] text-gray-400">{{ $attribute->code }}</code>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <span class="rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">{{ $attribute->type->label() }}</span>
                                @if ($attribute->unit) <span class="ml-1 text-xs text-gray-500">{{ $attribute->unit }}</span> @endif
                            </td>
                            <td class="px-5 py-3">
                                @if ($attribute->type === AttributeType::Select)
                                    <div class="flex max-w-sm flex-wrap gap-1">
                                        @foreach ($attribute->values->take(6) as $value)
                                            <span class="inline-flex items-center gap-1 rounded-full border border-gray-200 px-2 py-0.5 text-xs text-gray-700">
                                                @if ($value->color_hex)
                                                    <span class="h-2.5 w-2.5 rounded-full ring-1 ring-gray-300" style="background-color: {{ $value->color_hex }}"></span>
                                                @endif
                                                {{ $value->getTranslation('value', 'vi') }}
                                            </span>
                                        @endforeach
                                        @if ($attribute->values_count > 6)
                                            <span class="px-1 py-0.5 text-xs text-gray-400">+{{ $attribute->values_count - 6 }} more</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-gray-400">Free input</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-center tabular-nums {{ $attribute->categories_count ? 'text-gray-900' : 'text-gray-400' }}">{{ $attribute->categories_count }}</td>
                            <td class="px-5 py-3 text-center tabular-nums {{ $products ? 'text-gray-900' : 'text-gray-400' }}">{{ $products }}</td>
                            <td class="px-5 py-3 text-center">
                                @if ($attribute->is_filterable)
                                    <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-indigo-50 text-xs text-indigo-600" title="Used as a shop filter">✓</span>
                                @else
                                    <span class="text-gray-300">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-center tabular-nums text-gray-500">{{ $attribute->sort_order }}</td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('admin.attributes.edit', $attribute) }}" title="Edit" class="rounded-md p-2 text-gray-400 hover:bg-indigo-50 hover:text-indigo-600">
                                        <x-admin.icon name="edit" />
                                    </a>
                                    @if ($products)
                                        <span title="Cannot delete: products still use this spec" class="cursor-not-allowed rounded-md p-2 text-gray-200">
                                            <x-admin.icon name="trash" />
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('admin.attributes.destroy', $attribute) }}"
                                              onsubmit="return confirm(@js("Delete spec “{$name}”?".($attribute->categories_count ? " It will be removed from {$attribute->categories_count} ".Str::plural('category', $attribute->categories_count).'.' : '')))">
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
                            <td colspan="8" class="px-5 py-12 text-center">
                                @if ($filtering)
                                    <p class="text-sm text-gray-500">No specs match your search.</p>
                                    <a href="{{ route('admin.attributes.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Clear filters</a>
                                @else
                                    <p class="text-sm text-gray-500">No specs yet.</p>
                                    <a href="{{ route('admin.attributes.create') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Create the first spec</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($specs->hasPages())
            <div class="border-t border-gray-200 px-5 py-3">{{ $specs->links() }}</div>
        @endif
    </div>
</x-admin.layout>
