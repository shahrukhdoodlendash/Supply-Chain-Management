<?php

namespace App\Providers;

use App\Services\Inventory\LedgerStockBalanceProvider;
use App\Services\Inventory\StockBalanceProvider;
use App\Services\SettingService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SettingService::class);
        $this->app->bind(StockBalanceProvider::class, LedgerStockBalanceProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::before(function ($user, string $ability): ?bool {
            return $user->hasRole('Super Admin') ? true : null;
        });

        View::composer('*', function ($view): void {
            $settings = app(SettingService::class)->all();
            $view->with('siteSettings', $settings);
        });
    }
}
