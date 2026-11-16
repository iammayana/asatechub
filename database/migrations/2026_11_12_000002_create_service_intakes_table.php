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
        Schema::create('service_intakes', function (Blueprint $table) {
            $table->id();
            // Custody record is legally binding: restrict deletion
            $table->foreignId('service_job_id')->constrained('service_jobs')->restrictOnDelete();
            $table->foreignId('intake_staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('physical_condition_notes')->nullable();
            $table->text('accessories_verified')->nullable();
            $table->json('intake_photos')->nullable();

            // DEC-02 Immutable Consent & Fee Snapshot
            $table->unsignedInteger('disclosed_fee_kobo'); // FAIL-CLOSED: must be > 0 if fee policy applies
            $table->string('policy_version', 50);
            $table->text('policy_text_snapshot');
            $table->timestamp('acknowledged_at');
            $table->string('consent_method'); // in_person_verbal_staff_recorded, in_person_digital_counter_tick, online_customer_booking_checkbox
            $table->text('staff_attestation_note')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index('service_job_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_intakes');
    }
};
