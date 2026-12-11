{{-- Text input with label and error. `name` uses dot notation (name.vi -> name[vi]). --}}
@props(['name', 'label' => null, 'value' => null, 'type' => 'text', 'hint' => null])
@php
    $id = str_replace('.', '_', $name);
    $field = preg_replace('/\.([^.]+)/', '[$1]', $name);
@endphp
<div>
    @if ($label)
        <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }}</label>
    @endif
    <input id="{{ $id }}" name="{{ $field }}" type="{{ $type }}"
           @if ($type !== 'file') value="{{ old($name, $value) }}" @endif
           {{ $attributes->class(['w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500', 'border-red-500' => $errors->has($name)]) }}>
    @if ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @error($name) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
</div>
