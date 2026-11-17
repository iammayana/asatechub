<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Creates the customer payment evidence table, service payment ledger, and append-only financial audit events.
     */
    public function up(): void
    {
        // 1. Customer Payment Evidence (Private Storage & Review Status)
        Schema::create('service_payment_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->onDelete('restrict');

            $table->string('file_path', 255);
            $table->string('file_name', 255);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('mime_type', 100);

            $table->string('transfer_reference', 100)->nullable();
            $table->unsignedBigInteger('amount_declared_kobo')->nullable();
            $table->text('customer_notes')->nullable();

            $table->enum('review_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->enum('rejection_reason', [
                'amount_mismatch',
                'transfer_not_found',
                'receipt_unclear',
                'wrong_reference'
            ])->nullable();
            $table->text('staff_rejection_note')->nullable();

            $table->foreignId('reviewed_by_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict');
            $table->timestamp('reviewed_at')->nullable();

            $table->boolean('is_latest')->default(true);
            $table->timestamps();

            $table->index(['service_job_id', 'is_latest'], 'idx_spe_job_latest');
            $table->index('review_status', 'idx_spe_review_status');
        });

        // 2. Service Payments Ledger (Verified Credits, Applied Liabilites, and Excess Obligations)
        Schema::create('service_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->onDelete('restrict');

            $table->foreignId('payment_evidence_id')
                ->nullable()
                ->constrained('service_payment_evidence')
                ->onDelete('set null');

            $table->foreignId('staff_id')
                ->constrained('users')
                ->onDelete('restrict');

            $table->string('receiving_bank_name', 100);
            $table->string('receiving_account_number', 50);
            $table->string('bank_transaction_id', 100);
            $table->string('claim_identifier', 255);

            // Verified Cash vs Applied Repair Settlement
            $table->unsignedBigInteger('amount_verified_kobo');
            $table->unsignedBigInteger('amount_applied_kobo');

            // Excess Liability & Refund Obligation
            $table->unsignedBigInteger('excess_amount_kobo')->default(0);
            $table->string('excess_reference', 50)->nullable(); // EXC-YYYY-XXXX
            $table->enum('excess_status', [
                'none',
                'pending_owner_review',
                'refund_approved',
                'refund_completed',
                'credited_to_account',
                'cancelled'
            ])->default('none');
            $table->timestamp('refund_completed_at')->nullable();
            $table->string('refund_tx_id', 100)->nullable();
            $table->text('refund_notes')->nullable();

            $table->boolean('staff_attestation')->default(true);
            $table->text('staff_note')->nullable();

            $table->enum('status', ['verified', 'reversed'])->default('verified');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict');
            $table->text('reversal_reason')->nullable();

            $table->timestamp('verified_at')->useCurrent();
            $table->timestamps();

            $table->index('service_job_id', 'idx_sp_job');
            $table->index('claim_identifier', 'idx_sp_claim_identifier');
            $table->index('status', 'idx_sp_status');
            $table->index('excess_status', 'idx_sp_excess_status');
        });

        // 3. Append-Only Service Payment Audit Events
        Schema::create('service_payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->onDelete('restrict');

            $table->foreignId('service_payment_id')
                ->nullable()
                ->constrained('service_payments')
                ->onDelete('set null');

            $table->string('event_type', 50);
            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict');
            $table->string('actor_role', 50);
            $table->json('details');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['service_job_id', 'created_at'], 'idx_spev_job_created');
        });

        // 4. Augment service_jobs table with settlement and evidence tracking columns
        Schema::table('service_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('paid_amount_kobo')->default(0)->after('status');
            $table->enum('financial_settlement_status', [
                'unpaid',
                'partially_paid',
                'fully_paid',
                'fully_paid_with_excess'
            ])->default('unpaid')->after('paid_amount_kobo');
            $table->enum('evidence_review_status', [
                'none',
                'submitted',
                'approved',
                'rejected'
            ])->default('none')->after('financial_settlement_status');

            $table->index('financial_settlement_status', 'idx_sj_settlement_status');
            $table->index('evidence_review_status', 'idx_sj_evidence_review_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_jobs', function (Blueprint $table) {
            $table->dropIndex('idx_sj_settlement_status');
            $table->dropIndex('idx_sj_evidence_review_status');
            $table->dropColumn([
                'paid_amount_kobo',
                'financial_settlement_status',
                'evidence_review_status',
            ]);
        });

        Schema::dropIfExists('service_payment_events');
        Schema::dropIfExists('service_payments');
        Schema::dropIfExists('service_payment_evidence');
    }
};
