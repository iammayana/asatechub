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
        Schema::create('order_notifications', function (Blueprint $table) {
            $table->id();
            // Restrict deletion: notification records are audit evidence and must NEVER cascade delete with orders.
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('notification_type', 50)->index();
            $table->string('channel', 20)->default('email')->index();
            $table->string('recipient_role', 30)->nullable()->index();
            $table->string('recipient_email', 255)->index();
            // Statuses: pending, queued, processing, sent, failed_retryable, failed_terminal
            $table->string('status', 30)->default('pending')->index();
            $table->string('idempotency_key', 128)->unique();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable()->index();
            $table->string('claimed_by', 100)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'notification_type', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_notifications');
    }
};
