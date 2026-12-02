<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('headline', 255);
            $table->string('subtext', 500)->nullable();
            $table->string('button_text', 100)->nullable();
            $table->string('button_link', 500)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('image_alt_text', 255)->default('');
            $table->date('start_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedTinyInteger('active_lock_key')
                ->nullable()
                ->storedAs('CASE WHEN is_active = 1 THEN 1 ELSE NULL END');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique('active_lock_key', 'uq_banners_single_active');
            $table->index(['is_active', 'start_date', 'expiry_date'], 'idx_banners_active_dates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
