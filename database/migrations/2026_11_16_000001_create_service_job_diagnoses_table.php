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
        Schema::create('service_job_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')->constrained('service_jobs')->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();

            // Two-tier diagnostic visibility
            $table->text('internal_bench_notes'); // Private: technical notes, voltage readings, board logs
            $table->text('customer_summary');     // Public: plain language explanation shown to customer

            $table->string('diagnostic_status')->default('in_progress'); // in_progress, completed, unrepairable
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique('service_job_id');
            $table->index(['service_job_id', 'diagnostic_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_job_diagnoses');
    }
};
