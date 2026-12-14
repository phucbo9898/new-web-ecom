<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\Category;
use App\Services\CartService;
use App\Services\CompareService;
use App\Support\LocalizedUrlGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Translatable\Facades\Translatable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Replace the URL generator so route('x') resolves to the current locale's route (see LocalizedUrlGenerator).
        // Mirrors Illuminate\Routing\RoutingServiceProvider::registerUrlGenerator(); the framework's
        // extend() callbacks for 'url' (session/key resolvers, route rebinding) still apply.
        $this->app->singleton('url', function ($app) {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);

            return new LocalizedUrlGenerator(
                $routes,
                $app->rebinding('request', fn ($app, $request) => $app['url']->setRequest($request)),
                $app['config']['app.asset_url'],
            );
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Translated content (product names, slugs...) falls back to the default shop locale (vi) when empty.
        // UI strings use app.fallback_locale (en) instead, because lang/*.json keys are English.
        Translatable::fallback(fallbackLocale: config('app.default_locale'), fallbackAny: true);

        // Shop header menu: visible top-level categories with their visible children.
        View::composer('layouts.navigation', function ($view) {
            $visible = Category::visibleIds();
            $view->with('navCategories', Category::query()
                ->whereNull('parent_id')->whereIn('id', $visible)->orderBy('sort_order')
                ->with(['children' => fn ($q) => $q->whereIn('id', $visible)])
                ->get());
        });

        // Comparison list and cart count for the header badges and the Alpine stores
        // (no query for a guest with an empty comparison or no cart).
        View::composer('layouts.app', function ($view) {
            $view->with('compareItems', app(CompareService::class)->summary());
            $view->with('cartCount', app(CartService::class)->count());
        });

        // Super Admin passes every permission check.
        Gate::before(fn ($user) => $user instanceof Admin && $user->hasRole('Super Admin') ? true : null);
    }
}
