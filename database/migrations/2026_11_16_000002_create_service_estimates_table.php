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
        Schema::create('service_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')->constrained('service_jobs')->restrictOnDelete();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();

            $table->unsignedTinyInteger('version')->default(1);
            $table->string('estimate_type')->default('initial'); // initial, supplementary

            // Financial values in integer Kobo
            $table->unsignedInteger('parts_subtotal_kobo')->default(0);
            $table->unsignedInteger('labour_subtotal_kobo')->default(0);
            $table->unsignedInteger('absorbed_diagnosis_fee_kobo')->default(0);
            $table->unsignedInteger('total_payable_kobo'); // parts + labour (absorbs diagnosis fee under DEC-02)

            $table->string('status')->default('draft'); // draft, sent, approved, declined, superseded
            $table->date('valid_until')->nullable();
            $table->text('notes_to_customer')->nullable();

            // Hashed per-version decision token (SHA-256)
            $table->char('decision_token_hash', 64)->nullable()->unique();
            $table->timestamp('decision_token_expires_at')->nullable();
            $table->timestamp('decision_consumed_at')->nullable();

            // Customer decision audit trail
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('customer_decision_at')->nullable();
            $table->string('decision_ip_address', 45)->nullable();
            $table->text('decision_user_agent')->nullable();
            $table->text('customer_decline_reason')->nullable();

            $table->timestamps();

            $table->unique(['service_job_id', 'version']);
            $table->index(['service_job_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_estimates');
    }
};
