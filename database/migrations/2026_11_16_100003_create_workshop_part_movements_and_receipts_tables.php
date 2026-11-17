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
        Schema::create('workshop_part_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_part_id')->constrained('workshop_parts')->cascadeOnDelete();
            $table->enum('movement_type', [
                'restock',
                'transfer_from_retail',
                'job_allocation',
                'job_deallocation',
                'job_fitted',
                'damaged_writeoff',
                'count_adjustment',
            ]);
            $table->unsignedInteger('movement_version');
            $table->integer('delta_on_hand');
            $table->integer('delta_allocated');
            $table->unsignedInteger('before_on_hand');
            $table->unsignedInteger('after_on_hand');
            $table->unsignedInteger('before_allocated');
            $table->unsignedInteger('after_allocated');
            $table->string('reason', 100);
            $table->string('reference_id', 100);
            $table->foreignId('staff_id')->constrained('users');
            $table->foreignId('service_job_id')->nullable()->constrained('service_jobs')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['workshop_part_id', 'movement_version']);
            $table->index('reference_id');
            $table->index('created_at');
        });

        Schema::create('service_part_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_part_id')->nullable()->constrained('service_job_parts')->cascadeOnDelete();
            $table->foreignId('stocked_part_id')->nullable()->constrained('workshop_parts')->nullOnDelete();
            $table->unsignedInteger('quantity_received');
            $table->unsignedInteger('quantity_accepted')->default(0);
            $table->unsignedInteger('quantity_rejected')->default(0);
            $table->enum('condition_check', [
                'matches_spec_undamaged',
                'wrong_spec',
                'damaged',
                'short_quantity',
            ])->default('matches_spec_undamaged');
            $table->text('defect_notes')->nullable();
            $table->text('action_taken')->nullable();
            $table->string('supplier_name', 255)->nullable();
            $table->string('supplier_invoice_ref', 100)->nullable();
            $table->unsignedInteger('supplier_cost_kobo')->nullable(); // Owner-only visibility
            $table->foreignId('received_by_id')->constrained('users');
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();

            $table->index(['service_job_part_id', 'condition_check']);
            $table->index('supplier_invoice_ref');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_part_receipts');
        Schema::dropIfExists('workshop_part_movements');
    }
};
