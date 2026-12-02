<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('slug', 255)->unique('uq_projects_slug');
            $table->text('description');
            $table->string('client_type', 255)->nullable();
            $table->text('scope_summary')->nullable();
            $table->text('products_services_used')->nullable();
            $table->text('outcome')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->enum('status', ['draft', 'awaiting_approval', 'published', 'rejected', 'unpublished'])->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'sort_order'], 'idx_projects_status_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
