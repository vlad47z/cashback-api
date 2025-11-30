<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    private const SUPPORTED_LOCALES = ['en', 'de'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->header('Accept-Language', 'en');

        $locale = strtolower(substr($locale, 0, 2));

        if (!in_array($locale, self::SUPPORTED_LOCALES)) {
            $locale = 'en';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
