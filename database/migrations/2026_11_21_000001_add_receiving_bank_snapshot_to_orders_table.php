<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('receiving_bank_name', 100)->nullable()->after('total_amount_kobo');
            $table->string('receiving_account_name', 150)->nullable()->after('receiving_bank_name');
            $table->string('receiving_account_number', 20)->nullable()->after('receiving_account_name');

            $table->index('receiving_account_number', 'idx_orders_receiving_account');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_receiving_account');
            $table->dropColumn([
                'receiving_bank_name',
                'receiving_account_name',
                'receiving_account_number',
            ]);
        });
    }
};
