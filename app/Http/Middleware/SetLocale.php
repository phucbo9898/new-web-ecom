<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applied to every shop route group as "locale:{code}" (routes/web.php).
 * The locale comes from the URL prefix, never from the session, so each URL always renders one language (SEO).
 * The choice is remembered on the user's profile for emails.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next, ?string $locale = null): Response
    {
        $supported = config('app.supported_locales');
        $locale = in_array($locale, $supported, true) ? $locale : config('app.default_locale');

        App::setLocale($locale);
        Carbon::setLocale($locale);

        if ($request->hasSession() && $request->session()->get('locale') !== $locale) {
            $request->session()->put('locale', $locale);
        }

        $user = $request->user('web'); // shop customer only, never an admin
        if ($user && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->saveQuietly();
        }

        return $next($request);
    }
}
