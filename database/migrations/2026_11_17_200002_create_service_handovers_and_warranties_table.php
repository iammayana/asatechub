<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Stage 3.5: Custody Release, Handover Checklist & Warranty Activation (DEC-3.5-02 & DEC-3.5-03)
     */
    public function up(): void
    {
        Schema::create('service_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->cascadeOnDelete();
            $table->foreignId('service_collection_code_id')
                ->nullable()
                ->constrained('service_collection_codes')
                ->nullOnDelete();
            $table->foreignId('released_by_id')
                ->constrained('users');
            $table->string('collector_type', 20)->default('customer'); // 'customer' or 'representative'
            $table->string('collector_name', 255);
            $table->string('collector_phone', 50);
            $table->string('representative_relationship', 100)->nullable();
            $table->string('id_type_inspected', 50)->nullable(); // national_id, drivers_license, voters_card, passport, work_student_id
            $table->boolean('is_owner_override')->default(false);
            $table->string('override_reason', 255)->nullable();
            $table->foreignId('override_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('condition_verified')->default(true);
            $table->text('condition_notes')->nullable();
            $table->boolean('accessories_reconciled')->default(true);
            $table->text('accessories_notes')->nullable();
            $table->boolean('power_on_tested')->default(true);
            $table->boolean('customer_acknowledged')->default(true);
            $table->timestamp('acknowledged_at');
            $table->timestamp('released_at');
            $table->text('handover_notes')->nullable();
            $table->timestamps();

            $table->index(['service_job_id', 'released_at']);
        });

        Schema::create('service_warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->cascadeOnDelete();
            $table->foreignId('service_handover_id')
                ->constrained('service_handovers')
                ->cascadeOnDelete();
            $table->string('warranty_reference', 32)->unique();
            $table->unsignedSmallInteger('duration_days')->default(30);
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->string('status', 20)->default('active')->index(); // 'active', 'expired', 'voided', 'claimed'
            $table->json('coverage_snapshot')->nullable();
            $table->json('certificate_data')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['service_job_id', 'status']);
            $table->index(['starts_at', 'expires_at']);
        });

        Schema::create('service_warranty_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_sequence')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_warranty_sequences');
        Schema::dropIfExists('service_warranties');
        Schema::dropIfExists('service_handovers');
    }
};
