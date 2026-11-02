<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('restrict');
            $table->enum('status_type', ['payment', 'fulfilment', 'evidence', 'delay', 'cancellation']);
            $table->string('from_status', 50);
            $table->string('to_status', 50);
            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->string('actor_role', 50);
            $table->text('customer_message')->nullable();
            $table->text('internal_note')->nullable();
            $table->string('delay_reason', 100)->nullable();
            $table->timestamp('new_eta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_history');
    }
};
