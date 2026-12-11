@php $editing = $brand->exists; @endphp
<x-admin.layout :title="$editing ? 'Edit brand' : 'Add brand'">
    <form method="POST" enctype="multipart/form-data"
          action="{{ $editing ? route('admin.brands.update', $brand) : route('admin.brands.store') }}"
          class="grid gap-6 lg:grid-cols-3">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="General">
                <div class="space-y-4">
                    <x-admin.input name="name" label="Name *" :value="$brand->name" required />
                    <x-admin.input name="slug" label="Slug" :value="$brand->slug" hint="Used in shop filter links. Leave blank to generate it from the name." />
                </div>
            </x-admin.card>

            <x-admin.card title="Description">
                <div class="space-y-4">
                    <x-admin.textarea name="description.vi" label="Vietnamese" rows="4" :value="$brand->getTranslation('description', 'vi', false)" />
                    <x-admin.textarea name="description.en" label="English" rows="4" :value="$brand->getTranslation('description', 'en', false)" />
                    <p class="text-xs text-gray-500">The English description falls back to the Vietnamese one when left blank.</p>
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Settings">
                <div class="space-y-4">
                    <x-admin.input name="sort_order" label="Sort order" type="number" min="0" :value="$brand->sort_order ?? 0" />
                    <input type="hidden" name="is_active" value="0">
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-indigo-600"
                               @checked(old('is_active', $brand->is_active))> Visible in the store
                    </label>
                </div>
            </x-admin.card>

            <x-admin.card title="Logo">
                @if ($url = $brand->getFirstMediaUrl('logo'))
                    <img src="{{ $url }}" alt="" class="mb-3 h-24 w-24 rounded border border-gray-200 bg-white object-contain p-2">
                    <label class="mb-3 flex items-center gap-2 text-sm">
                        <input type="checkbox" name="remove_logo" value="1" class="rounded border-gray-300 text-red-600"> Remove current logo
                    </label>
                @endif
                <x-admin.input name="logo" type="file" accept="image/jpeg,image/png,image/webp" hint="JPG, PNG or WebP, up to 2 MB." />
            </x-admin.card>

            <div class="flex gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ $editing ? 'Save changes' : 'Create brand' }}</button>
                <a href="{{ route('admin.brands.index') }}" class="rounded-md border px-4 py-2 text-sm hover:bg-gray-50">Cancel</a>
            </div>
        </div>
    </form>
</x-admin.layout>
