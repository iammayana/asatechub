<?php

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
        Schema::create('service_job_status_histories', function (Blueprint $table) {
            $table->id();
            // Restrict deletion: append-only operational timeline
            $table->foreignId('service_job_id')->constrained('service_jobs')->restrictOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('customer_note')->nullable(); // Customer-facing timeline update
            $table->text('internal_note')->nullable(); // Staff-only bench/intake note
            $table->timestamp('created_at')->useCurrent();

            $table->index('service_job_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_job_status_histories');
    }
};
