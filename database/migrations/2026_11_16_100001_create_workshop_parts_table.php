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
        Schema::create('workshop_parts', function (Blueprint $table) {
            $table->id();
            $table->string('part_number', 50)->unique();
            $table->string('name', 255);
            $table->text('compatibility_notes')->nullable();
            $table->string('category', 50)->default('laptops');
            $table->string('unit_of_measure', 50)->default('pcs');
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('allocated')->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(2); // POL-3.3-02 default: 2 units
            $table->unsignedInteger('cost_price_kobo')->nullable(); // Owner-only visibility
            $table->unsignedInteger('selling_price_kobo')->default(0);
            $table->string('location', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('movement_version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index('category');
            $table->index('is_active');
            $table->index('low_stock_threshold');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workshop_parts');
    }
};
