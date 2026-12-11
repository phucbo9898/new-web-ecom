<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin area is English only (validation messages, enum labels, dates).
 * Unlike SetLocale it touches neither the session nor users.locale, so the shop language
 * of a customer sharing the session is left alone.
 */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale('en');
        Carbon::setLocale('en');

        return $next($request);
    }
}
