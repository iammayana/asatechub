<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('whatsapp_phone', 30)->nullable()->after('phone');
            $table->boolean('optional_order_updates_email')->default(true)->after('is_active');
            $table->boolean('optional_service_updates_email')->default(true)->after('optional_order_updates_email');
        });

        Schema::create('email_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('current_email');
            $table->string('new_email')->index();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->string('requested_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'consumed_at', 'invalidated_at'], 'ecr_user_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_change_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'whatsapp_phone',
                'optional_order_updates_email',
                'optional_service_updates_email',
            ]);
        });
    }
};
