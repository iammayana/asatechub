<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_pages', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['about_section', 'service_description', 'legal_page'])->index();
            $table->string('title', 255);
            $table->string('slug', 255)->unique('uq_content_pages_slug');
            $table->longText('body')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->enum('status', ['draft', 'awaiting_approval', 'published', 'rejected', 'unpublished'])->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'status', 'sort_order'], 'idx_content_pages_type_status_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_pages');
    }
};
