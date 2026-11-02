<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            // Restrict deletion of products when movement history exists
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('restrict');
            $table->enum('movement_type', ['physical', 'reservation', 'reconciliation']);
            $table->integer('delta_on_hand')->default(0);
            $table->integer('delta_reserved')->default(0);
            $table->integer('before_on_hand');
            $table->integer('after_on_hand');
            $table->integer('before_reserved');
            $table->integer('after_reserved');
            $table->enum('reason', [
                'order_reserved',
                'order_expired',
                'order_cancelled',
                'order_fulfilled',
                'restock',
                'damaged',
                'count_adjustment'
            ]);
            $table->string('reference_id', 50)->nullable(); // e.g. ASH-2026-0001
            $table->foreignId('staff_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'created_at']);
            $table->index('reference_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
