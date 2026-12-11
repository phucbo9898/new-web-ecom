@props(['alternateUrls' => null])
@php
    $labels = ['vi' => 'Tiếng Việt', 'en' => 'English'];
    $current = app()->getLocale();
@endphp
<x-dropdown align="right" width="48">
    <x-slot name="trigger">
        <button type="button" class="inline-flex items-center gap-1 rounded-md px-2 py-2 text-sm font-medium text-gray-600 hover:text-gray-900"
                aria-label="{{ __('Language') }}">
            🌐 {{ strtoupper($current) }}
        </button>
    </x-slot>
    <x-slot name="content">
        @foreach (config('app.supported_locales') as $locale)
            <x-dropdown-link :href="$alternateUrls[$locale] ?? current_url_for_locale($locale)" hreflang="{{ $locale }}" lang="{{ $locale }}"
                             @class(['font-semibold' => $locale === $current])>
                {{ $labels[$locale] ?? strtoupper($locale) }}
            </x-dropdown-link>
        @endforeach
    </x-slot>
</x-dropdown>
