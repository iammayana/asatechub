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
        Schema::create('service_job_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')->constrained('service_jobs')->cascadeOnDelete();
            $table->foreignId('service_estimate_item_id')->nullable()->constrained('service_estimate_items')->nullOnDelete();
            $table->foreignId('stocked_part_id')->nullable()->constrained('workshop_parts')->nullOnDelete();
            $table->string('part_name', 255);
            $table->text('spec_compatibility')->nullable();
            $table->unsignedInteger('quantity_needed')->default(1);
            $table->unsignedInteger('quantity_allocated')->default(0);
            $table->unsignedInteger('quantity_received')->default(0);
            $table->unsignedInteger('quantity_fitted')->default(0);
            $table->unsignedInteger('quantity_returned')->default(0);
            $table->enum('status', [
                'needed',
                'ordered',
                'allocated',
                'received',
                'fitted',
                'removed',
            ])->default('needed');
            $table->enum('source_type', [
                'workshop_stock',
                'supplier_order',
                'retail_transfer',
            ])->default('workshop_stock');
            $table->foreignId('requested_by_id')->constrained('users');
            $table->timestamp('requested_at')->useCurrent();
            $table->text('customer_summary_reason')->nullable();
            $table->string('supplier_name', 255)->nullable();
            $table->unsignedInteger('supplier_cost_kobo')->nullable(); // Owner-only visibility
            $table->string('order_reference', 100)->nullable();
            $table->timestamp('ordered_at')->nullable();
            $table->foreignId('ordered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fitted_at')->nullable();
            $table->foreignId('fitted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('removal_reason')->nullable();
            $table->foreignId('removed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->index(['service_job_id', 'status']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_job_parts');
    }
};
