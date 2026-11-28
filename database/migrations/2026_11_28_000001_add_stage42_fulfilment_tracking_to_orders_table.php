<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dateTime('promised_eta')->nullable()->after('delay_new_eta');
            $table->dateTime('delay_resolved_at')->nullable()->after('delayed_at');
            $table->dateTime('ready_for_collection_at')->nullable()->after('dispatched_at');
            $table->unsignedInteger('failed_attempts_count')->default(0)->after('ready_for_collection_at');
            $table->string('received_by_name', 150)->nullable()->after('delivered_at');
            $table->dateTime('customer_confirmed_receipt_at')->nullable()->after('received_by_name');
            $table->enum('fulfilment_cycle', ['initial', 'redelivery'])->default('initial')->after('stock_reservation_status');
            $table->unsignedInteger('redelivery_count')->default(0)->after('fulfilment_cycle');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE order_status_history MODIFY COLUMN status_type ENUM('payment', 'fulfilment', 'evidence', 'delay', 'cancellation', 'problem') NOT NULL"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE order_status_history MODIFY COLUMN status_type ENUM('payment', 'fulfilment', 'evidence', 'delay', 'cancellation') NOT NULL"
            );
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'promised_eta',
                'delay_resolved_at',
                'ready_for_collection_at',
                'failed_attempts_count',
                'received_by_name',
                'customer_confirmed_receipt_at',
                'fulfilment_cycle',
                'redelivery_count',
            ]);
        });
    }
};
