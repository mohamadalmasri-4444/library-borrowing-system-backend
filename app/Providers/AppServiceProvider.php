<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // ApiResponse builds the response envelope itself, so resources must not add their own "data" wrapper.
        JsonResource::withoutWrapping();

        Password::defaults(fn () => Password::min(8));

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // General limit for the whole API: per user when logged in, per IP otherwise.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user('sanctum')?->id ?: $request->ip()));

        // Login brute-force protection: 5 attempts / minute per phone + IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('phone')).'|'.$request->ip()));
    }
}
