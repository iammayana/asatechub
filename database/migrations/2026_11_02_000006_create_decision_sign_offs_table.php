<?php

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
        Schema::create('decision_sign_offs', function (Blueprint $table) {
            $table->id();
            $table->string('decision_key')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('recommended_option');
            $table->json('options');
            $table->string('selected_option')->nullable();
            $table->string('status')->default('unsigned')->index(); // 'unsigned', 'signed_off'
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->text('signoff_notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('decision_sign_offs');
    }
};
