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
        Schema::create('order_collection_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->text('code_encrypted');
            $table->unsignedSmallInteger('key_version')->default(1);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('expires_at');
            $table->enum('status', ['active', 'used', 'expired', 'locked', 'revoked'])->default('active');
            $table->foreignId('reissued_from_id')->nullable()->constrained('order_collection_codes')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index('code_hash');
        });

        Schema::create('order_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->enum('handover_type', ['collection'])->default('collection');
            $table->foreignId('collection_code_id')->nullable()->constrained('order_collection_codes')->nullOnDelete();
            $table->string('collector_name', 255);
            $table->string('collector_phone', 50);
            $table->string('collector_relationship', 100)->nullable();
            $table->string('id_type_presented', 100)->nullable();
            $table->string('id_reference_masked', 100)->nullable();
            $table->boolean('recipient_signature_present')->default(false);
            $table->boolean('is_owner_override')->default(false);
            $table->text('owner_override_reason')->nullable();
            $table->foreignId('staff_user_id')->constrained('users');
            $table->dateTime('handed_over_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique('order_id', 'unique_order_handover');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_handovers');
        Schema::dropIfExists('order_collection_codes');
    }
};
