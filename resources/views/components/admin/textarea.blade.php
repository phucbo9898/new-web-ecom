{{-- Textarea with label and error. `name` uses dot notation (description.vi -> description[vi]). --}}
@props(['name', 'label' => null, 'value' => null, 'rows' => 3])
@php
    $id = str_replace('.', '_', $name);
    $field = preg_replace('/\.([^.]+)/', '[$1]', $name);
@endphp
<div>
    @if ($label)
        <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }}</label>
    @endif
    <textarea id="{{ $id }}" name="{{ $field }}" rows="{{ $rows }}"
              {{ $attributes->class(['w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500', 'border-red-500' => $errors->has($name)]) }}>{{ old($name, $value) }}</textarea>
    @error($name) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
</div>
