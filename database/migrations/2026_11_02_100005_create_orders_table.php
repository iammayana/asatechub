<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique(); // e.g. ASH-2026-0001
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');

            // Unique scoped idempotency protection
            $table->string('idempotency_key', 64)->nullable();
            $table->string('idempotency_scope', 64)->nullable();
            $table->string('payload_checksum', 64)->nullable();

            // Cryptographic guest security (SHA-256 hash only)
            $table->string('guest_token_hash', 64)->nullable();

            // Customer details
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone', 50);

            // Fulfilment details
            $table->enum('fulfilment_type', ['delivery', 'collection']);
            $table->text('delivery_address')->nullable();
            $table->string('delivery_city', 100)->nullable();
            $table->string('delivery_state', 100)->nullable();

            // Exact integer minor units (kobo)
            $table->unsignedBigInteger('subtotal_kobo');
            $table->unsignedBigInteger('delivery_fee_kobo')->default(0);
            $table->unsignedBigInteger('total_amount_kobo');

            // Decoupled orthogonal state machines
            $table->enum('payment_status', [
                'awaiting_payment',
                'verification_pending',
                'paid',
                'expired',
                'refunded',
                'partially_refunded'
            ])->default('awaiting_payment');

            $table->enum('evidence_review_status', [
                'none',
                'pending',
                'approved',
                'rejected'
            ])->default('none');

            $table->enum('fulfilment_status', [
                'awaiting_payment',
                'processing',
                'picking',
                'packed',
                'ready',
                'ready_for_collection',
                'shipped',
                'delivered',
                'collected',
                'cancelled'
            ])->default('awaiting_payment');

            $table->enum('stock_reservation_status', [
                'reserved',
                'released',
                'deducted'
            ])->default('reserved');

            // Parallel delay metadata (preserves underlying structural fulfilment stage)
            $table->boolean('is_delayed')->default(false);
            $table->string('delay_reason', 100)->nullable();
            $table->timestamp('delay_new_eta')->nullable();
            $table->text('delay_customer_message')->nullable();
            $table->timestamp('delayed_at')->nullable();

            // Cancellation request metadata (for verification_pending client requests)
            $table->boolean('cancellation_requested')->default(false);
            $table->text('cancellation_request_reason')->nullable();
            $table->timestamp('cancellation_requested_at')->nullable();

            // Collection strategy fields (kept inactive pending DEC-03 sign-off)
            $table->string('collection_verification_method', 50)->nullable();
            $table->string('collection_code', 20)->nullable();

            // Expiry and resolution dates
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamps();

            // Database-level unique constraint on scoped idempotency key
            $table->unique(['idempotency_key', 'idempotency_scope'], 'uq_order_idempotency');
            $table->index(['payment_status', 'expires_at']);
            $table->index('guest_token_hash');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
