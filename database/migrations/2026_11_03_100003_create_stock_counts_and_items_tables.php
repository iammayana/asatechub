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
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_reference', 30)->unique(); // STK-YYYY-XXXX
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected'])->default('draft');
            $table->foreignId('created_by_staff_id')
                ->constrained('users')
                ->onDelete('restrict');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_staff_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            // Restrict deletion: submitted/approved counts are immutable audit records and must NOT cascade delete
            $table->foreignId('stock_count_id')
                ->constrained('stock_counts')
                ->onDelete('restrict');
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('restrict');
            $table->integer('snapshot_on_hand');
            $table->integer('snapshot_reserved');
            $table->unsignedBigInteger('snapshot_version');
            $table->timestamp('snapshot_captured_at');
            $table->integer('counted_quantity');
            $table->integer('difference'); // variance = counted_quantity - snapshot_on_hand
            $table->enum('reason_code', [
                'damaged_faulty',
                'stocktake_correction',
                'delivery_received',
                'in_store_sale',
                'return_to_stock',
            ])->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['stock_count_id', 'product_id'], 'uq_stock_count_items_session_product');
            $table->index(['product_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
    }
};
