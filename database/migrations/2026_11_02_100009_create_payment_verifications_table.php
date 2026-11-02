<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('restrict');
            $table->foreignId('payment_evidence_id')
                ->nullable()
                ->constrained('payment_evidence')
                ->onDelete('set null');
            $table->foreignId('staff_id')
                ->constrained('users')
                ->onDelete('restrict');
            $table->enum('action', ['approved', 'rejected']);
            $table->string('receiving_bank_name', 100);
            $table->string('receiving_account_number', 50);
            $table->string('bank_transaction_id', 100)->nullable();
            $table->unsignedBigInteger('verified_amount_kobo');
            $table->enum('rejection_reason', [
                'amount_mismatch',
                'transfer_not_found',
                'receipt_unclear',
                'wrong_reference'
            ])->nullable();
            $table->text('staff_note')->nullable();

            // Enforces that an approved bank credit cannot be double-applied across multiple orders.
            // Nullable for rejected records (MySQL allows multiple NULLs in a UNIQUE index).
            $table->string('approved_credit_identifier', 255)->nullable()->unique('uq_approved_credit_identifier');

            $table->timestamp('verified_at')->useCurrent();

            $table->index(['order_id', 'action']);
            $table->index('staff_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_verifications');
    }
};
