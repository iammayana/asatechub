<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('display_name', 255);
            $table->string('organisation', 255)->nullable();
            $table->string('product_or_service', 500);
            $table->text('testimonial_text');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->boolean('has_permission')->default(false);
            $table->string('consent_text_version', 32)->nullable();
            $table->text('consent_text_snapshot')->nullable();
            $table->timestamp('permission_recorded_at')->nullable();
            $table->enum('status', ['awaiting_approval', 'published', 'rejected', 'unpublished'])->default('awaiting_approval');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'published_at'], 'idx_testimonials_status_pub');
            $table->index(['user_id'], 'idx_testimonials_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testimonials');
    }
};
