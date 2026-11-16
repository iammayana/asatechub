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
        Schema::create('service_fee_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')->constrained('service_jobs')->restrictOnDelete();

            $table->string('fee_type')->default('diagnostic_fee_declined'); // diagnostic_fee_declined, unrepairable_exception_fee, inspection_fee
            $table->unsignedInteger('amount_kobo');
            $table->string('status')->default('assessed'); // assessed, paid, waived, no_charge

            // Legal consent verification reference
            $table->boolean('exceptional_consent_proven')->default(false);
            $table->text('consent_terms_snapshot')->nullable();

            // Owner-only waiver tracking
            $table->foreignId('waived_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('waived_at')->nullable();
            $table->text('waiver_reason')->nullable();

            // Stage 3.4 link (deferred)
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference')->nullable();

            $table->timestamps();

            $table->index(['service_job_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_fee_assessments');
    }
};
