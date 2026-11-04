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
        Schema::create('staff_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('email', 255);
            $table->string('email_normalized', 255);
            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();
            $table->string('token_hash', 64)->unique('uq_staff_invitations_token_hash');
            $table->foreignId('invited_by_staff_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by_staff_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            // Virtual generated column: derives normalized email when pending (unaccepted and unrevoked), NULL otherwise
            $table->string('active_pending_email', 255)
                ->virtualAs("CASE WHEN accepted_at IS NULL AND revoked_at IS NULL THEN email_normalized ELSE NULL END");

            // Database engine enforced uniqueness: prevents concurrent or duplicate usable pending invitations for the same email
            $table->unique('active_pending_email', 'uq_staff_invitations_single_active_pending');

            // Auxiliary performance indexes
            $table->index(['email_normalized'], 'idx_staff_invitations_email_normalized');
            $table->index(['expires_at', 'accepted_at', 'revoked_at'], 'idx_staff_invitations_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
    }
};
