<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->onDelete('restrict');
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('brand', 100);
            $table->string('model', 100)->nullable();
            $table->enum('condition', ['brand_new', 'open_box', 'certified_refurbished'])
                ->default('brand_new');
            $table->string('spec_summary');
            $table->json('specifications');
            $table->unsignedBigInteger('base_price_kobo');
            $table->unsignedBigInteger('compare_at_price_kobo')->nullable();
            $table->unsignedBigInteger('cost_price_kobo')->nullable(); // Owner-only, never public
            $table->boolean('is_published')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->timestamps();

            $table->index(['category_id', 'is_published']);
            $table->index('brand');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
