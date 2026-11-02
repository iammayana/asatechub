<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            // Restrict deletion of orders when line items exist
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('restrict');
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('restrict');
            $table->string('product_name');
            $table->string('product_spec_summary');
            $table->unsignedBigInteger('unit_price_kobo');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('line_total_kobo');
            $table->timestamps();

            $table->index(['order_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
