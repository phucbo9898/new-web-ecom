@php
    $editing = $category->exists;
    $locales = ['vi' => 'Tiếng Việt', 'en' => 'Tiếng Anh'];
    $selectedSpecs = $editing ? $category->specs->keyBy('id') : collect();
@endphp
<x-admin.layout :title="$editing ? 'Sửa danh mục' : 'Thêm danh mục'">
    <form method="POST" enctype="multipart/form-data"
          action="{{ $editing ? route('admin.categories.update', $category) : route('admin.categories.store') }}"
          class="grid gap-6 lg:grid-cols-3">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="space-y-6 lg:col-span-2">
            @foreach ($locales as $locale => $language)
                <x-admin.card :title="$language">
                    <div class="space-y-4">
                        <x-admin.input :name="'name.'.$locale" :label="'Tên'.($locale === 'vi' ? ' *' : '')"
                                       :value="$category->getTranslation('name', $locale, false)" :required="$locale === 'vi'" />
                        <x-admin.input :name="'slug.'.$locale" label="Slug" :value="$category->getTranslation('slug', $locale, false)"
                                       hint="Để trống để tự tạo từ tên{{ $locale === 'en' ? ' (tên tiếng Việt nếu chưa có tên tiếng Anh)' : '' }}." />
                        <x-admin.textarea :name="'description.'.$locale" label="Mô tả" :value="$category->getTranslation('description', $locale, false)" />
                        <x-admin.input :name="'meta_title.'.$locale" label="Meta title" :value="$category->getTranslation('meta_title', $locale, false)" />
                        <x-admin.textarea :name="'meta_description.'.$locale" label="Meta description" rows="2"
                                          :value="$category->getTranslation('meta_description', $locale, false)" />
                    </div>
                </x-admin.card>
            @endforeach

            <x-admin.card title="Thông số kỹ thuật của danh mục">
                <p class="mb-3 text-sm text-gray-500">Chọn các thông số mà sản phẩm trong danh mục này sử dụng (dùng cho form sản phẩm, bộ lọc và trang so sánh).</p>
                @error('specs') <p class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs uppercase text-gray-500">
                        <tr><th class="py-2">Dùng</th><th class="py-2">Thông số</th><th class="py-2">Bắt buộc</th><th class="py-2">Thứ tự</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($attributes as $attribute)
                            @php
                                $pivot = $selectedSpecs->get($attribute->id)?->pivot;
                                $key = "specs.{$attribute->id}";
                            @endphp
                            <tr>
                                <td class="py-2"><input type="checkbox" name="specs[{{ $attribute->id }}][enabled]" value="1" class="rounded border-gray-300 text-indigo-600"
                                                        @checked(old("$key.enabled", (bool) $pivot))></td>
                                <td class="py-2">{{ $attribute->getTranslation('name', 'vi') }} <span class="text-xs text-gray-400">({{ $attribute->code }})</span></td>
                                <td class="py-2"><input type="checkbox" name="specs[{{ $attribute->id }}][is_required]" value="1" class="rounded border-gray-300 text-indigo-600"
                                                        @checked(old("$key.is_required", $pivot?->is_required))></td>
                                <td class="py-2"><input type="number" min="0" name="specs[{{ $attribute->id }}][sort_order]" class="w-20 rounded-md border-gray-300 text-sm"
                                                        value="{{ old("$key.sort_order", $pivot?->sort_order ?? $attribute->sort_order) }}"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Thiết lập">
                <div class="space-y-4">
                    <div>
                        <label for="parent_id" class="mb-1 block text-sm font-medium text-gray-700">Danh mục cha</label>
                        <select id="parent_id" name="parent_id" class="w-full rounded-md border-gray-300 text-sm shadow-sm">
                            <option value="">— Không có (danh mục gốc) —</option>
                            @foreach ($parents as $parent)
                                <option value="{{ $parent->id }}" @selected((string) old('parent_id', $category->parent_id) === (string) $parent->id)>
                                    {{ str_repeat('— ', $parent->depth) }}{{ $parent->getTranslation('name', 'vi') }}
                                </option>
                            @endforeach
                        </select>
                        @error('parent_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <x-admin.input name="icon" label="Biểu tượng" :value="$category->icon" hint="Tên icon hoặc emoji, ví dụ 📱." />
                    <x-admin.input name="sort_order" label="Thứ tự" type="number" min="0" :value="$category->sort_order ?? 0" />
                    <input type="hidden" name="is_active" value="0">
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-indigo-600"
                               @checked(old('is_active', $category->is_active))> Hiển thị trên cửa hàng
                    </label>
                </div>
            </x-admin.card>

            <x-admin.card title="Ảnh">
                @if ($url = $category->getFirstMediaUrl('image'))
                    <img src="{{ $url }}" alt="" class="mb-3 h-32 w-32 rounded object-cover">
                    <label class="mb-3 flex items-center gap-2 text-sm">
                        <input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300 text-red-600"> Xoá ảnh hiện tại
                    </label>
                @endif
                <x-admin.input name="image" type="file" accept="image/jpeg,image/png,image/webp" hint="JPG, PNG hoặc WebP, tối đa 2MB." />
            </x-admin.card>

            <div class="flex gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ $editing ? 'Lưu thay đổi' : 'Tạo danh mục' }}</button>
                <a href="{{ route('admin.categories.index') }}" class="rounded-md border px-4 py-2 text-sm hover:bg-gray-50">Huỷ</a>
            </div>
        </div>
    </form>
</x-admin.layout>
