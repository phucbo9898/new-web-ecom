{{-- A filter dropdown for <x-admin.filter-bar>; submits the form when changed. --}}
@props(['name', 'options' => [], 'placeholder' => 'Tất cả'])
<select name="{{ $name }}" onchange="this.form.requestSubmit()" aria-label="{{ $placeholder }}"
        {{ $attributes->class('rounded-md border-gray-300 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500') }}>
    <option value="">{{ $placeholder }}</option>
    @foreach ($options as $value => $label)
        <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $label }}</option>
    @endforeach
</select>
