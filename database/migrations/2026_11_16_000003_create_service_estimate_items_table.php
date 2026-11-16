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
        Schema::create('service_estimate_items', function (Blueprint $table) {
            $table->id();
            // Restrict on delete preserves historical financial evidence
            $table->foreignId('service_estimate_id')->constrained('service_estimates')->restrictOnDelete();

            $table->string('item_type'); // 'part' or 'labour'
            $table->string('description');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedInteger('unit_price_kobo');
            $table->unsignedInteger('total_price_kobo');
            $table->boolean('is_absorbed_diagnosis')->default(false);

            $table->timestamps();

            $table->index(['service_estimate_id', 'item_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_estimate_items');
    }
};
