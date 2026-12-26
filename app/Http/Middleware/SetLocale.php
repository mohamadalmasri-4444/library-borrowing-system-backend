<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language of the request:
 *   1) Accept-Language header (ar | en)        -> what the app currently displays
 *   2) the logged-in user's preferred_language -> saved preference
 *   3) APP_LOCALE                              -> default (ar)
 */
final class SetLocale
{
    /** @var list<string> */
    public const SUPPORTED = ['ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);

        App::setLocale($locale);
        Carbon::setLocale($locale);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);

        return $response;
    }

    private function resolve(Request $request): string
    {
        // getLanguages() is already sorted by the client's q-values (e.g. "ar-SY,ar;q=0.9,en;q=0.8").
        foreach ($request->getLanguages() as $language) {
            $code = strtolower(substr($language, 0, 2));

            if (in_array($code, self::SUPPORTED, true)) {
                return $code;
            }
        }

        // This middleware runs before route authentication, so ask the sanctum guard explicitly.
        $preferred = $request->user('sanctum')?->preferred_language?->value;

        if (is_string($preferred) && in_array($preferred, self::SUPPORTED, true)) {
            return $preferred;
        }

        $default = (string) config('app.locale');

        return in_array($default, self::SUPPORTED, true) ? $default : 'ar';
    }
}
