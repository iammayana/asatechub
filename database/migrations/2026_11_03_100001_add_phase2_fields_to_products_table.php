<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku', 50)->nullable()->unique()->after('slug');
            $table->text('short_description')->nullable()->after('model');
            $table->longText('full_description')->nullable()->after('short_description');
            $table->string('warranty_note')->nullable()->after('condition');
            $table->string('delivery_note')->nullable()->after('warranty_note');
            $table->string('bin_location', 50)->nullable()->after('delivery_note');
            $table->boolean('is_draft')->default(true)->after('is_published');
            $table->boolean('is_archived')->default(false)->after('is_draft');

            $table->index(['is_published', 'is_archived', 'category_id'], 'idx_products_storefront_filter');
        });

        // BACKFILL: Ensure existing published products remain 100% visible on storefront
        DB::table('products')->where('is_published', true)->update([
            'is_draft' => false,
            'is_archived' => false,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('idx_products_storefront_filter');
            $table->dropColumn([
                'sku',
                'short_description',
                'full_description',
                'warranty_note',
                'delivery_note',
                'bin_location',
                'is_draft',
                'is_archived',
            ]);
        });
    }
};
