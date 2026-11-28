<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_problems', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('restrict');
            $table->foreignId('affected_order_item_id')
                ->nullable()
                ->constrained('order_items')
                ->onDelete('set null');
            $table->foreignId('submitted_by_user_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->enum('submitted_by_actor_type', ['customer', 'guest', 'staff']);
            $table->enum('problem_type', [
                'wrong_item',
                'damaged_item',
                'order_not_received',
                'missing_item',
                'collection_issue',
                'other',
            ]);
            $table->text('description');
            $table->json('evidence_paths')->nullable();
            $table->enum('status', [
                'reported',
                'investigating',
                'triage_redeliver',
                'triage_replace',
                'triage_refund',
                'resolved',
                'closed',
            ])->default('reported');
            $table->enum('triage_decision', [
                'redeliver',
                'replace',
                'refund',
                'investigate',
            ])->nullable();
            $table->text('triage_notes')->nullable();
            $table->text('customer_resolution_note')->nullable();
            $table->foreignId('triaged_by_user_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->dateTime('triaged_at')->nullable();
            $table->foreignId('resolved_by_user_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_problems');
    }
};
