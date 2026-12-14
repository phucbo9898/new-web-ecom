<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head', ['metaDescription' => null, 'alternateUrls' => $alternateUrls])
        <meta name="robots" content="noindex">
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="flex min-h-screen flex-col items-center bg-gray-100 pt-6 sm:justify-center sm:pt-0">
            <div class="flex w-full max-w-md items-center justify-between px-6 sm:px-0">
                <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold">
                    <x-application-logo class="h-10 w-10 fill-current text-indigo-600" />
                    {{ config('app.name') }}
                </a>
                <x-shop.language-switcher :alternate-urls="$alternateUrls" />
            </div>

            <div class="mt-6 w-full overflow-hidden bg-white px-6 py-4 shadow-md sm:max-w-md sm:rounded-lg">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
