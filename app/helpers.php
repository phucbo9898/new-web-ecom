<?php

use App\Support\LocalizedUrlGenerator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

if (! function_exists('localized_route')) {
    /** URL of a shop route in a specific locale, e.g. localized_route('home', 'en'). */
    function localized_route(string $name, string $locale, mixed $parameters = [], bool $absolute = true): string
    {
        /** @var LocalizedUrlGenerator $url */
        $url = app('url');

        return $url->routeForLocale($name, $locale, $parameters, $absolute);
    }
}

if (! function_exists('current_url_for_locale')) {
    /**
     * The current page in another locale (language switcher / hreflang).
     * Falls back to that locale's home page when the current route is not a shop route.
     * Pages whose parameters are translated (product/category slugs) should pass their own $parameters.
     */
    function current_url_for_locale(string $locale, ?array $parameters = null): string
    {
        $route = Route::current();
        $name = $route?->getName();

        if (! $name || str_starts_with($name, 'admin.')) {
            return localized_route('home', $locale);
        }

        $query = request()->query();
        $url = localized_route($name, $locale, $parameters ?? $route->parameters());

        return $query ? $url.'?'.http_build_query($query) : $url;
    }
}

if (! function_exists('format_vnd')) {
    /** 25990000 -> "25.990.000 ₫" */
    function format_vnd(?int $amount): string
    {
        return number_format((int) $amount, 0, ',', '.').' ₫';
    }
}

if (! function_exists('route_is')) {
    /** Like request()->routeIs(), but ignores the locale name prefix ("en.dashboard" matches "dashboard"). */
    function route_is(string ...$patterns): bool
    {
        $name = Route::currentRouteName();

        if (! $name) {
            return false;
        }

        /** @var LocalizedUrlGenerator $url */
        $url = app('url');
        $base = $url->baseName($name);

        foreach ($patterns as $pattern) {
            if (Str::is($pattern, $base)) {
                return true;
            }
        }

        return false;
    }
}
