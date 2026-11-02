<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('restrict');
            $table->string('transfer_reference', 100); // Customer-entered narration
            $table->unsignedBigInteger('amount_declared_kobo');
            $table->string('receipt_file_path')->nullable();
            $table->string('receipt_file_mime', 100)->nullable();
            $table->unsignedInteger('receipt_file_size')->nullable();
            $table->timestamp('uploaded_at')->useCurrent();
            $table->boolean('is_latest')->default(true);

            $table->index(['order_id', 'is_latest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_evidence');
    }
};
