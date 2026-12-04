<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // One bucket per source (not per IP: providers send from many addresses).
        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(
            (int) config('webhooks.rate_limit_per_minute')
        )->by('webhooks:'.$request->route('source')));
    }
}
