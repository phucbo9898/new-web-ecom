<?php

namespace App\Support;

use Illuminate\Routing\UrlGenerator;

/**
 * Shop routes are registered once per locale: the default locale (vi) without prefix or name prefix,
 * other locales with URL prefix "/{locale}" and name prefix "{locale}." (see routes/web.php).
 *
 * route('products.show', ...) therefore resolves to the route of the *current* locale when one exists,
 * so Blade views, controllers and Breeze auth code never need to know about locales.
 * Names that already carry a locale prefix (route('en.home')) and admin routes are left untouched.
 */
class LocalizedUrlGenerator extends UrlGenerator
{
    public function route($name, $parameters = [], $absolute = true)
    {
        if (is_string($name)) {
            $name = $this->localizedName($name, app()->getLocale());
        }

        return parent::route($name, $parameters, $absolute);
    }

    /** URL of the given route in a specific locale (language switcher, hreflang). */
    public function routeForLocale(string $name, string $locale, mixed $parameters = [], bool $absolute = true): string
    {
        return parent::route($this->localizedName($this->baseName($name), $locale), $parameters, $absolute);
    }

    public function localizedName(string $name, string $locale): string
    {
        if ($this->hasLocalePrefix($name) || $locale === config('app.default_locale')) {
            return $name;
        }

        $candidate = $locale.'.'.$name;

        return $this->routes->hasNamedRoute($candidate) ? $candidate : $name;
    }

    /** "en.products.show" -> "products.show" */
    public function baseName(string $name): string
    {
        foreach (config('app.supported_locales') as $locale) {
            if (str_starts_with($name, $locale.'.')) {
                return substr($name, strlen($locale) + 1);
            }
        }

        return $name;
    }

    private function hasLocalePrefix(string $name): bool
    {
        return $this->baseName($name) !== $name;
    }
}
