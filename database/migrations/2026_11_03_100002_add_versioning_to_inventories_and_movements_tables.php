<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add movement_version to inventories (default 0 for products with zero movements)
        Schema::table('inventories', function (Blueprint $table) {
            $table->unsignedBigInteger('movement_version')->default(0)->after('low_stock_threshold');
        });

        // 2. Add inventory_version to inventory_movements (nullable initially for safe backfill)
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('inventory_version')->nullable()->after('movement_type');
        });

        // 3. Deterministic Historical Backfill
        // For each product, assign strictly sequential versions (1..N) to historical movements
        // ordered deterministically by created_at asc, id asc.
        $allProductIds = DB::table('inventory_movements')
            ->pluck('product_id')
            ->merge(DB::table('inventories')->pluck('product_id'))
            ->unique();

        foreach ($allProductIds as $productId) {
            $movements = DB::table('inventory_movements')
                ->where('product_id', $productId)
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id']);

            $version = 1;
            foreach ($movements as $movement) {
                DB::table('inventory_movements')
                    ->where('id', $movement->id)
                    ->update(['inventory_version' => $version]);
                $version++;
            }

            $currentMaxVersion = count($movements);
            DB::table('inventories')
                ->where('product_id', $productId)
                ->update(['movement_version' => $currentMaxVersion]);
        }

        // 4. Enforce NOT NULL and unique per-product sequence index
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('inventory_version')->nullable(false)->change();
            $table->unique(['product_id', 'inventory_version'], 'uq_inv_movements_prod_version');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropUnique('uq_inv_movements_prod_version');
            $table->dropColumn('inventory_version');
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->dropColumn('movement_version');
        });
    }
};
