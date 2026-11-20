<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('picked_quantity')->default(0)->after('quantity');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('courier_name', 150)->nullable()->after('collection_code');
            $table->string('courier_tracking_reference', 150)->nullable()->after('courier_name');
            $table->dateTime('dispatched_at')->nullable()->after('paid_at');
            $table->dateTime('delivered_at')->nullable()->after('dispatched_at');
            $table->dateTime('collected_at')->nullable()->after('delivered_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'courier_name',
                'courier_tracking_reference',
                'dispatched_at',
                'delivered_at',
                'collected_at',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('picked_quantity');
        });
    }
};
