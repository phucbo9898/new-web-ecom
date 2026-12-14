{{-- Shared <head> for shop layouts. Expects $title, optional $metaDescription, $noindex and $alternateUrls ([locale => url]). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
@if (! empty($metaDescription))
    <meta name="description" content="{{ $metaDescription }}">
@endif
@if (! empty($noindex))
    <meta name="robots" content="noindex, follow">
@endif

{{-- hreflang alternates: every page exists in each supported language. --}}
@foreach (config('app.supported_locales') as $locale)
    <link rel="alternate" hreflang="{{ $locale }}" href="{{ $alternateUrls[$locale] ?? current_url_for_locale($locale) }}">
@endforeach
<link rel="alternate" hreflang="x-default" href="{{ $alternateUrls[config('app.default_locale')] ?? current_url_for_locale(config('app.default_locale')) }}">

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
@vite(['resources/css/app.css', 'resources/js/app.js'])
