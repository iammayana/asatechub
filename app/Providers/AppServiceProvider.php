<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\StaffInvitation;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockIn;
use App\Policies\AuditLogPolicy;
use App\Policies\InventoryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\ReportPolicy;
use App\Policies\StaffPolicy;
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
        Gate::policy(StaffInvitation::class, StaffPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        // Explicit Report Gate abilities
        Gate::define('view-sales-reports', [ReportPolicy::class, 'viewSales']);
        Gate::define('view-orders-reports', [ReportPolicy::class, 'viewOrders']);
        Gate::define('view-payments-reports', [ReportPolicy::class, 'viewPayments']);
        Gate::define('view-low-stock-reports', [ReportPolicy::class, 'viewLowStock']);
        Gate::define('view-cost-margin-reports', [ReportPolicy::class, 'viewCostMargin']);
    }
}
