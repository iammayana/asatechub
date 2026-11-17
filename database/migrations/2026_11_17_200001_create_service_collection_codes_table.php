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
     * Stage 3.5: Cryptographic Single-Use Collection Codes (DEC-3.5-01 Option B)
     */
    public function up(): void
    {
        Schema::create('service_collection_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_job_id')
                ->constrained('service_jobs')
                ->cascadeOnDelete();
            $table->string('code_hash', 64)->index();
            $table->text('code_encrypted');
            $table->string('status', 20)->default('active')->index();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->foreignId('consumed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoked_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['service_job_id', 'status']);
        });

        // Add collection hold tracking columns to service_jobs
        Schema::table('service_jobs', function (Blueprint $table) {
            $table->boolean('has_collection_hold')->default(false)->after('financial_settlement_status');
            $table->string('collection_hold_reason', 255)->nullable()->after('has_collection_hold');
            $table->timestamp('collection_hold_placed_at')->nullable()->after('collection_hold_reason');
            $table->foreignId('collection_hold_placed_by_id')->nullable()->after('collection_hold_placed_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_collection_codes');

        Schema::table('service_jobs', function (Blueprint $table) {
            $table->dropForeign(['collection_hold_placed_by_id']);
            $table->dropColumn([
                'has_collection_hold',
                'collection_hold_reason',
                'collection_hold_placed_at',
                'collection_hold_placed_by_id',
            ]);
        });
    }
};
