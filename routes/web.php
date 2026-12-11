<?php

use Illuminate\Support\Facades\Route;

/*
| Shop routes are registered once per supported locale:
|   vi (default): no URL prefix, plain route names       -> /login,    route name "login"
|   en:           URL prefix "/en", name prefix "en."   -> /en/login, route name "en.login"
| App\Support\LocalizedUrlGenerator makes route('login') resolve to the current locale's route,
| so views and controllers always use the plain name. Add shop routes to routes/shop.php, not here.
| Admin routes live in routes/admin.php (registered in bootstrap/app.php).
*/

foreach (config('app.supported_locales') as $locale) {
    $isDefault = $locale === config('app.default_locale');

    Route::middleware("locale:{$locale}")
        ->prefix($isDefault ? '' : $locale)
        ->name($isDefault ? '' : "{$locale}.")
        ->group(function () use ($locale) {
            require __DIR__.'/shop.php';
        });
}
