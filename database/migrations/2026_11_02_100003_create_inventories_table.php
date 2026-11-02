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
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')
                ->unique()
                ->constrained('products')
                ->onDelete('restrict');
            $table->integer('on_hand')->default(0);
            $table->integer('reserved')->default(0);
            $table->integer('low_stock_threshold')->default(3);
            $table->timestamps();
        });

        // Add database-level check constraints for mathematical invariants
        $driver = DB::getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('ALTER TABLE inventories ADD CONSTRAINT chk_inventories_on_hand_positive CHECK (on_hand >= 0)');
            DB::statement('ALTER TABLE inventories ADD CONSTRAINT chk_inventories_reserved_positive CHECK (reserved >= 0)');
            DB::statement('ALTER TABLE inventories ADD CONSTRAINT chk_inventories_available_non_negative CHECK (on_hand >= reserved)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventories');
    }
};
