<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Creates both the atomic receipt sequence counter table and the official service receipts table.
     */
    public function up(): void
    {
        // 1. Atomic Sequence Counter Table for Service Receipts (RCP-YYYY-XXXX)
        Schema::create('service_receipt_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique('uq_service_receipt_seq_year');
            $table->unsignedInteger('last_sequence')->default(0);
            $table->timestamps();
        });

        // 2. Official Service Receipts (Frozen Snapshots of Labor and Stage 3.3 Fitted Parts)
        Schema::create('service_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->onDelete('restrict');

            $table->foreignId('service_payment_id')
                ->nullable()
                ->constrained('service_payments')
                ->onDelete('set null');

            $table->string('receipt_number', 50)->unique('uq_service_receipt_number'); // RCP-YYYY-XXXX

            $table->foreignId('issued_by_id')
                ->constrained('users')
                ->onDelete('restrict');

            $table->string('customer_name', 100);
            $table->string('customer_phone', 50);
            $table->string('customer_email', 100)->nullable();

            $table->unsignedBigInteger('amount_paid_kobo');
            $table->unsignedBigInteger('total_service_amount_kobo');
            $table->unsignedBigInteger('balance_remaining_kobo')->default(0);

            // Frozen Snapshots (Immutable financial tax audit trail)
            $table->json('fitted_parts_snapshot');
            $table->json('services_rendered_snapshot');
            $table->json('payment_methods_summary');
            $table->text('excess_credit_note')->nullable();

            $table->enum('status', ['issued', 'voided'])->default('issued');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict');
            $table->text('void_reason')->nullable();

            $table->timestamp('issued_at')->useCurrent();
            $table->timestamps();

            $table->index('service_job_id', 'idx_sr_job');
            $table->index('status', 'idx_sr_status');
            $table->index('receipt_number', 'idx_sr_receipt_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_receipts');
        Schema::dropIfExists('service_receipt_sequences');
    }
};
