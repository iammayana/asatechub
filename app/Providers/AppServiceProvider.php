<?php

namespace App\Providers;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockIn;
use App\Policies\InventoryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\StockAlertPolicy;
use App\Policies\StockCountPolicy;
use App\Policies\StockInPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Inventory::class, InventoryPolicy::class);
        Gate::policy(StockIn::class, StockInPolicy::class);
        Gate::policy(StockCount::class, StockCountPolicy::class);
        Gate::policy(StockAlert::class, StockAlertPolicy::class);
    }
}
