<?php

namespace App\Providers;

use App\Contracts\AccountingSystem;
use App\Contracts\InvoiceExtractor;
use App\Services\Accounting\SandboxAccounting;
use App\Services\Extraction\FallbackExtractor;
use App\Services\Extraction\TextExtractor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(InvoiceExtractor::class, fn ($app) => $app->make(
            config('invoices.ai.enabled') ? FallbackExtractor::class : TextExtractor::class
        ));
        $this->app->bind(AccountingSystem::class, SandboxAccounting::class);
    }

    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
