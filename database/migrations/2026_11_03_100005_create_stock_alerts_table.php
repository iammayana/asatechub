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
        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('alertable_type', 255);
            $table->unsignedBigInteger('alertable_id');
            $table->enum('kind', ['shop_product', 'stocked_part'])
                ->default('shop_product');
            $table->integer('threshold');
            $table->integer('metric_at_breach');
            $table->enum('status', ['new', 'acknowledged', 'resolved'])
                ->default('new');

            // Virtual generated column: derives 'OPEN' for new/acknowledged and NULL for resolved
            $table->string('open_lock', 10)
                ->virtualAs("CASE WHEN status IN ('new', 'acknowledged') THEN 'OPEN' ELSE NULL END");

            $table->foreignId('acknowledged_by_staff_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->timestamp('acknowledged_at')->nullable();

            $table->foreignId('resolved_by_movement_id')
                ->nullable()
                ->constrained('inventory_movements')
                ->onDelete('set null');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            // Database engine enforced uniqueness: permits unlimited NULL rows (resolved alerts), exactly one 'OPEN'
            $table->unique(['alertable_type', 'alertable_id', 'open_lock'], 'uq_stock_alerts_single_open');
            $table->index(['status', 'kind'], 'idx_stock_alerts_status_kind');
            $table->index(['alertable_type', 'alertable_id'], 'idx_stock_alerts_alertable');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
    }
};
