{{--
    Single image field with preview: shows the current image (with a "remove" toggle) and a preview of
    the newly chosen file before saving. Type and size are checked in the browser too (the server still validates).
    <x-admin.image-upload name="logo" remove-name="remove_logo" :current="$url" :max-kb="2048" />
--}}
@props(['name', 'removeName', 'current' => null, 'maxKb' => 2048, 'fit' => 'object-cover'])
@php $types = ['image/jpeg', 'image/png', 'image/webp']; @endphp
<div x-data="{
        current: @js($current),
        preview: null,
        remove: @js((bool) old($removeName)),
        problem: null,
        pick(event) {
            const file = event.target.files[0];
            this.problem = null;
            if (this.preview) URL.revokeObjectURL(this.preview);
            this.preview = null;
            if (!file) return;
            if (!@js($types).includes(file.type)) this.problem = `${file.name} is not a JPG, PNG or WebP image.`;
            else if (file.size > {{ $maxKb }} * 1024) this.problem = `${file.name} is larger than {{ round($maxKb / 1024, 1) }} MB.`;
            if (this.problem) { event.target.value = ''; return; }
            this.preview = URL.createObjectURL(file);
            this.remove = false;
        },
        clear() { this.$refs.file.value = ''; if (this.preview) URL.revokeObjectURL(this.preview); this.preview = null; },
     }">
    <div class="mb-3 flex items-start gap-3">
        <div class="relative flex h-32 w-32 shrink-0 items-center justify-center overflow-hidden rounded-md border border-gray-200 bg-gray-50">
            <template x-if="preview"><img :src="preview" alt="Preview" class="h-full w-full {{ $fit }}"></template>
            <template x-if="!preview && current"><img :src="current" alt="Current image" class="h-full w-full {{ $fit }}" :class="remove && 'opacity-30'"></template>
            <span x-show="!preview && !current" class="text-xs text-gray-400">No image</span>
            <span x-show="preview" class="absolute left-1 top-1 rounded bg-indigo-600 px-1.5 py-0.5 text-[10px] font-medium text-white">New</span>
        </div>
        <div class="space-y-2 text-sm">
            <button type="button" x-show="preview" @click="clear()" class="text-gray-600 hover:text-gray-900">Cancel new image</button>
            <label x-show="current && !preview" class="flex items-center gap-2">
                <input type="checkbox" name="{{ $removeName }}" value="1" x-model="remove" class="rounded border-gray-300 text-red-600"> Remove current image
            </label>
        </div>
    </div>
    <input type="file" name="{{ $name }}" x-ref="file" accept="{{ implode(',', $types) }}" @change="pick($event)"
           class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
    <p class="mt-1 text-xs text-gray-500">JPG, PNG or WebP, up to {{ round($maxKb / 1024, 1) }} MB.</p>
    <p x-show="problem" x-text="problem" class="mt-1 text-sm text-red-600"></p>
    @error($name) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
</div>
