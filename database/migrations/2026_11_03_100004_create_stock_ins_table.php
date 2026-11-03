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
        Schema::create('stock_ins', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique(); // REC-YYYY-XXXX
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('restrict');
            $table->integer('quantity_received');
            $table->unsignedBigInteger('supplier_cost_kobo')->nullable(); // Owner-only confidential cost
            $table->string('supplier_name', 255)->nullable();
            $table->string('delivery_reference', 100)->nullable();
            $table->enum('status', ['pending_approval', 'approved', 'rejected'])
                ->default('pending_approval');
            $table->foreignId('created_by_staff_id')
                ->constrained('users')
                ->onDelete('restrict');
            $table->foreignId('approved_by_staff_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'product_id'], 'idx_stock_ins_status_product');
            $table->index('reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_ins');
    }
};
