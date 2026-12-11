<x-admin.layout title="Danh mục">
    <div class="mb-4 flex items-center justify-between">
        <p class="text-sm text-gray-500">{{ count($categories) }} danh mục</p>
        <a href="{{ route('admin.categories.create') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">+ Thêm danh mục</a>
    </div>

    <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-medium uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-3">Tên</th>
                    <th class="px-4 py-3">Slug</th>
                    <th class="px-4 py-3 text-right">Sản phẩm</th>
                    <th class="px-4 py-3 text-right">Thông số</th>
                    <th class="px-4 py-3 text-right">Thứ tự</th>
                    <th class="px-4 py-3">Trạng thái</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($categories as $category)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3" style="padding-left: {{ $category->depth * 1.5 }}rem">
                                @if ($category->depth) <span class="text-gray-300">└</span> @endif
                                @if ($url = $category->getFirstMediaUrl('image'))
                                    <img src="{{ $url }}" alt="" class="h-8 w-8 rounded object-cover">
                                @endif
                                <div>
                                    <p class="font-medium">{{ $category->getTranslation('name', 'vi') }}</p>
                                    <p class="text-xs text-gray-500">{{ $category->getTranslation('name', 'en', false) ?: '— chưa dịch' }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <p>vi: {{ $category->getTranslation('slug', 'vi') }}</p>
                            <p>en: {{ $category->getTranslation('slug', 'en') }}</p>
                        </td>
                        <td class="px-4 py-3 text-right">{{ $category->products_count }}</td>
                        <td class="px-4 py-3 text-right">{{ $category->specs_count }}</td>
                        <td class="px-4 py-3 text-right">{{ $category->sort_order }}</td>
                        <td class="px-4 py-3">
                            @if ($category->is_active)
                                <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800">Hiển thị</span>
                            @else
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Ẩn</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('admin.categories.edit', $category) }}" class="text-indigo-600 hover:underline">Sửa</a>
                            <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="ml-3 inline"
                                  onsubmit="return confirm('Xoá danh mục này?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 hover:underline">Xoá</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Chưa có danh mục nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin.layout>
