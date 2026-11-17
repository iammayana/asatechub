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
        Schema::create('retail_to_workshop_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('workshop_part_id')->nullable()->constrained('workshop_parts')->nullOnDelete();
            $table->foreignId('service_job_id')->nullable()->constrained('service_jobs')->nullOnDelete();
            $table->foreignId('service_job_part_id')->nullable()->constrained('service_job_parts')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('product_cost_kobo')->nullable(); // Owner-only visibility
            $table->enum('status', [
                'pending_owner_approval',
                'approved',
                'rejected',
                'reversed',
            ])->default('pending_owner_approval');
            $table->foreignId('initiated_by_id')->constrained('users');
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('notes')->nullable();
            $table->string('reversal_reference', 50)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('product_id');
            $table->index('workshop_part_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('retail_to_workshop_transfers');
    }
};
