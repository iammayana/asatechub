<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_page_id')->constrained('content_pages')->cascadeOnDelete();
            $table->string('image_path', 500);
            $table->string('alt_text', 255);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->index(['content_page_id', 'display_order'], 'idx_content_images_page_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_images');
    }
};
