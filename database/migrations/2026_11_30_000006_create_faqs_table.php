<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 500);
            $table->text('answer');
            $table->enum('category', ['orders', 'payments', 'delivery', 'repairs', 'returns_refunds']);
            $table->unsignedInteger('sort_order')->default(0);
            $table->enum('status', ['draft', 'awaiting_approval', 'published', 'rejected', 'unpublished'])->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['category', 'status', 'sort_order'], 'idx_faqs_cat_status_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
