<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StockCountItem;
use App\Models\StockIn;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class ProductAdministrationService
{
    /**
     * Official six categories per AGENTS.md §2.
     */
    public const OFFICIAL_CATEGORIES = [
        'laptops',
        'desktops',
        'projectors',
        'printers',
        'accessories',
        'other-ict-equipment',
    ];

    /**
     * Create a new draft product.
     *
     * @param User $actor
     * @param array<string, mixed> $payload
     * @return Product
     * @throws AuthorizationException|ValidationException
     */
    public function createDraft(User $actor, array $payload): Product
    {
        if (!$actor->is_active || (!$actor->isOwner() && !$actor->isSales())) {
            throw new AuthorizationException('Unauthorized: Only active Owner or Sales staff can create products.');
        }

        $this->validateRolePricingPerms($actor, $payload);
        $category = $this->resolveCategory($payload['category_id'] ?? null);

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => ['Product name is required.']]);
        }

        $slug = Str::slug($name);
        if (Product::where('slug', $slug)->exists()) {
            $slug .= '-' . Str::lower(Str::random(6));
        }

        $sku = !empty($payload['sku']) ? trim((string) $payload['sku']) : null;
        if ($sku !== null && Product::where('sku', $sku)->exists()) {
            throw ValidationException::withMessages(['sku' => ["The SKU '{$sku}' is already in use by another product."]]);
        }

        return DB::transaction(function () use ($actor, $category, $name, $slug, $sku, $payload) {
            $product = Product::create([
                'category_id' => $category->id,
                'name' => $name,
                'slug' => $slug,
                'sku' => $sku,
                'brand' => trim((string) ($payload['brand'] ?? '')),
                'model' => trim((string) ($payload['model'] ?? '')),
                'condition' => $payload['condition'] ?? 'brand_new',
                'spec_summary' => trim((string) ($payload['spec_summary'] ?? 'Standard Specifications')),
                'specifications' => $payload['specifications'] ?? [],
                'short_description' => $payload['short_description'] ?? null,
                'full_description' => $payload['full_description'] ?? null,
                'warranty_note' => $payload['warranty_note'] ?? null,
                'delivery_note' => $payload['delivery_note'] ?? null,
                'bin_location' => $payload['bin_location'] ?? null,
                'base_price_kobo' => (int) ($payload['base_price_kobo'] ?? 0),
                'compare_at_price_kobo' => isset($payload['compare_at_price_kobo']) ? (int) $payload['compare_at_price_kobo'] : null,
                'cost_price_kobo' => ($actor->isOwner() && isset($payload['cost_price_kobo'])) ? (int) $payload['cost_price_kobo'] : null,
                'is_published' => false,
                'is_draft' => true,
                'is_archived' => false,
            ]);

            // Initialize inventory baseline
            Inventory::create([
                'product_id' => $product->id,
                'on_hand' => 0,
                'reserved' => 0,
                'low_stock_threshold' => isset($payload['low_stock_threshold']) ? (int) $payload['low_stock_threshold'] : 2,
                'movement_version' => 0,
            ]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'product.created',
                'auditable_type' => Product::class,
                'auditable_id' => $product->id,
                'new_values' => [
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'category' => $category->slug,
                    'base_price_kobo' => $product->base_price_kobo,
                    'is_draft' => true,
                ],
            ]);

            return $product;
        });
    }

    /**
     * Update product details with server-authoritative role field allowlist.
     *
     * @param User $actor
     * @param Product $product
     * @param array<string, mixed> $payload
     * @return Product
     * @throws AuthorizationException|ValidationException
     */
    public function updateProduct(User $actor, Product $product, array $payload): Product
    {
        if (!$actor->is_active || (!$actor->isOwner() && !$actor->isSales())) {
            throw new AuthorizationException('Unauthorized: Only active Owner or Sales staff can update products.');
        }

        // Strict Owner-only price modification enforcement
        if (array_key_exists('base_price_kobo', $payload)) {
            $newPrice = (int) $payload['base_price_kobo'];
            if (!$actor->isOwner() && $newPrice !== (int) $product->base_price_kobo) {
                throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can modify product selling prices.');
            }
        }

        // Strict Owner-only cost price enforcement
        if (array_key_exists('cost_price_kobo', $payload) && !$actor->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Confidential cost prices are strictly Owner-only.');
        }

        if (isset($payload['category_id'])) {
            $category = $this->resolveCategory($payload['category_id']);
            $product->category_id = $category->id;
        }

        if (!empty($payload['sku'])) {
            $sku = trim((string) $payload['sku']);
            if (Product::where('sku', $sku)->where('id', '!=', $product->id)->exists()) {
                throw ValidationException::withMessages(['sku' => ["The SKU '{$sku}' is already in use by another product."]]);
            }
            $product->sku = $sku;
        }

        $oldValues = $product->only([
            'name', 'brand', 'model', 'condition', 'base_price_kobo', 'cost_price_kobo', 'is_published', 'is_archived'
        ]);

        // Role-safe field assignments
        if (isset($payload['name'])) $product->name = trim((string) $payload['name']);
        if (isset($payload['brand'])) $product->brand = trim((string) $payload['brand']);
        if (isset($payload['model'])) $product->model = trim((string) $payload['model']);
        if (isset($payload['condition'])) $product->condition = $payload['condition'];
        if (isset($payload['spec_summary'])) $product->spec_summary = trim((string) $payload['spec_summary']);
        if (isset($payload['specifications'])) $product->specifications = $payload['specifications'];
        if (array_key_exists('short_description', $payload)) $product->short_description = $payload['short_description'];
        if (array_key_exists('full_description', $payload)) $product->full_description = $payload['full_description'];
        if (array_key_exists('warranty_note', $payload)) $product->warranty_note = $payload['warranty_note'];
        if (array_key_exists('delivery_note', $payload)) $product->delivery_note = $payload['delivery_note'];
        if (array_key_exists('bin_location', $payload)) $product->bin_location = $payload['bin_location'];

        // Owner-only financial modifications
        if ($actor->isOwner()) {
            if (isset($payload['base_price_kobo'])) $product->base_price_kobo = (int) $payload['base_price_kobo'];
            if (array_key_exists('compare_at_price_kobo', $payload)) {
                $product->compare_at_price_kobo = $payload['compare_at_price_kobo'] !== null ? (int) $payload['compare_at_price_kobo'] : null;
            }
            if (array_key_exists('cost_price_kobo', $payload)) {
                $product->cost_price_kobo = $payload['cost_price_kobo'] !== null ? (int) $payload['cost_price_kobo'] : null;
            }
        }

        $product->save();

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'product.updated',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
            'old_values' => $oldValues,
            'new_values' => $product->only(array_keys($oldValues)),
        ]);

        return $product;
    }

    /**
     * Publish product after publication checklist validation (Owner only).
     *
     * @param User $actor
     * @param Product $product
     * @return Product
     * @throws AuthorizationException|ValidationException
     */
    public function publish(User $actor, Product $product): Product
    {
        if (!$actor->is_active || !$actor->isOwner()) {
            throw new AuthorizationException('Only the Business Owner can authorize product publication.');
        }

        if ($product->is_archived) {
            throw new LogicException("Archived product '{$product->name}' cannot be published directly. Restore from archive first.");
        }

        // Publication checklist verification per ADMIN-PRODUCTS-SPEC.md §6
        $errors = [];
        if (empty(trim((string) $product->name))) {
            $errors['name'] = ['Product name is required for publication.'];
        }

        if (empty($product->category_id)) {
            $errors['category'] = ['Category is required for publication.'];
        } else {
            $category = Category::find($product->category_id);
            if (!$category || !in_array($category->slug, self::OFFICIAL_CATEGORIES, true)) {
                $errors['category'] = ['A valid approved ASATECHUB category is required for publication.'];
            }
        }

        if (empty(trim((string) $product->brand))) {
            $errors['brand'] = ['Brand is required for publication.'];
        }

        if (empty(trim((string) $product->model))) {
            $errors['model'] = ['Model is required for publication.'];
        }

        if (empty(trim((string) $product->spec_summary))) {
            $errors['spec_summary'] = ['Specification summary is required for publication.'];
        }

        if ((int) $product->base_price_kobo <= 0) {
            $errors['base_price_kobo'] = ['Product selling price must be greater than zero kobo before publication.'];
        }

        if (empty($product->condition)) {
            $errors['condition'] = ['Product condition is required for publication.'];
        }

        // Unique approved SKU check
        $sku = trim((string) $product->sku);
        if ($sku === '') {
            $errors['sku'] = ['A unique approved SKU is required for publication.'];
        } elseif (Product::where('sku', $sku)->where('id', '!=', $product->id)->exists()) {
            $errors['sku'] = ["The SKU '{$sku}' is already in use by another product."];
        }

        // Primary photo + non-empty alt text check
        $primaryImage = $product->images()->where('is_primary', true)->first();
        if (!$primaryImage || empty(trim((string) $primaryImage->image_path))) {
            $errors['primary_image'] = ['A primary product photo is required before publication.'];
        } elseif (empty(trim((string) $primaryImage->alt_text))) {
            $errors['primary_image_alt'] = ['Descriptive alt text is required for the primary product photo before publication.'];
        }

        // Inventory tracking check
        if (!$product->inventory) {
            $errors['inventory'] = ['Product inventory tracking must be initialized before publication.'];
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        $product->update([
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'product.published',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
            'new_values' => ['is_published' => true],
        ]);

        return $product->fresh();
    }

    /**
     * Unpublish product (Owner only).
     */
    public function unpublish(User $actor, Product $product): Product
    {
        if (!$actor->is_active || !$actor->isOwner()) {
            throw new AuthorizationException('Only the Business Owner can unpublish products.');
        }

        $product->update([
            'is_published' => false,
            'is_draft' => true,
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'product.unpublished',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
            'new_values' => ['is_published' => false, 'is_draft' => true],
        ]);

        return $product->fresh();
    }

    /**
     * Archive product (Owner only). Historical orders are preserved.
     */
    public function archive(User $actor, Product $product): Product
    {
        if (!$actor->is_active || !$actor->isOwner()) {
            throw new AuthorizationException('Only the Business Owner can archive products.');
        }

        $product->update([
            'is_archived' => true,
            'is_published' => false,
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'product.archived',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
            'new_values' => ['is_archived' => true, 'is_published' => false],
        ]);

        return $product->fresh();
    }

    /**
     * Safely duplicate a product without copying stock ledger history.
     */
    public function duplicate(User $actor, Product $product): Product
    {
        if (!$actor->is_active || (!$actor->isOwner() && !$actor->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can duplicate products.');
        }

        $newSlug = $product->slug . '-copy-' . Str::lower(Str::random(5));

        return DB::transaction(function () use ($actor, $product, $newSlug) {
            $duplicate = Product::create([
                'category_id' => $product->category_id,
                'name' => $product->name . ' (Copy)',
                'slug' => $newSlug,
                'sku' => null, // Duplicates require fresh SKU
                'brand' => $product->brand,
                'model' => $product->model,
                'condition' => $product->condition,
                'spec_summary' => $product->spec_summary,
                'specifications' => $product->specifications,
                'short_description' => $product->short_description,
                'full_description' => $product->full_description,
                'warranty_note' => $product->warranty_note,
                'delivery_note' => $product->delivery_note,
                'bin_location' => $product->bin_location,
                'base_price_kobo' => $product->base_price_kobo,
                'compare_at_price_kobo' => $product->compare_at_price_kobo,
                'cost_price_kobo' => $actor->isOwner() ? $product->cost_price_kobo : null,
                'is_published' => false,
                'is_draft' => true,
                'is_archived' => false,
            ]);

            // Fresh independent inventory row with zero movements
            Inventory::create([
                'product_id' => $duplicate->id,
                'on_hand' => 0,
                'reserved' => 0,
                'low_stock_threshold' => $product->inventory?->low_stock_threshold ?? 2,
                'movement_version' => 0,
            ]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'product.duplicated',
                'auditable_type' => Product::class,
                'auditable_id' => $duplicate->id,
                'new_values' => [
                    'source_product_id' => $product->id,
                    'new_product_id' => $duplicate->id,
                ],
            ]);

            return $duplicate;
        });
    }

    /**
     * Delete product only if no historical orders, movements, counts, or restocks exist.
     */
    public function delete(User $actor, Product $product): bool
    {
        if (!$actor->is_active || !$actor->isOwner()) {
            throw new AuthorizationException('Only the Business Owner can delete products.');
        }

        if (OrderItem::where('product_id', $product->id)->exists()) {
            throw new LogicException("Cannot delete product '{$product->name}' (ID: {$product->id}) because customer orders reference it. Archive the product instead.");
        }

        if (InventoryMovement::where('product_id', $product->id)->exists()) {
            throw new LogicException("Cannot delete product '{$product->name}' (ID: {$product->id}) because inventory movements exist.");
        }

        if (StockIn::where('product_id', $product->id)->exists()) {
            throw new LogicException("Cannot delete product '{$product->name}' (ID: {$product->id}) because restock delivery records exist.");
        }

        if (StockCountItem::where('product_id', $product->id)->exists()) {
            throw new LogicException("Cannot delete product '{$product->name}' (ID: {$product->id}) because physical stocktake count records exist.");
        }

        return DB::transaction(function () use ($actor, $product) {
            $productId = $product->id;
            $productName = $product->name;

            if ($product->inventory) {
                $product->inventory->delete();
            }

            $product->delete();

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'product.deleted',
                'auditable_type' => Product::class,
                'auditable_id' => $productId,
                'old_values' => ['name' => $productName],
            ]);

            return true;
        });
    }

    private function resolveCategory(mixed $categoryId): Category
    {
        $category = is_numeric($categoryId)
            ? Category::find($categoryId)
            : Category::where('slug', (string) $categoryId)->first();

        if (!$category) {
            throw ValidationException::withMessages(['category_id' => ['The specified category does not exist.']]);
        }

        if (!in_array($category->slug, self::OFFICIAL_CATEGORIES, true)) {
            throw ValidationException::withMessages(['category_id' => ["Category '{$category->slug}' is not one of the six approved ASATECHUB categories."]]);
        }

        return $category;
    }

    private function validateRolePricingPerms(User $actor, array $payload): void
    {
        if (!$actor->isOwner()) {
            if (isset($payload['base_price_kobo']) && (int) $payload['base_price_kobo'] > 0) {
                throw new AuthorizationException('SECURITY VIOLATION: Sales staff cannot set product selling prices. Prices must be configured by the Business Owner.');
            }
            if (isset($payload['cost_price_kobo'])) {
                throw new AuthorizationException('SECURITY VIOLATION: Confidential cost prices are strictly Owner-only.');
            }
        }
    }

    /**
     * Idempotent, non-destructive reconciliation method for orphan product photograph files.
     * Checks that no surviving database record references a candidate file before unlinking.
     * Default mode is dry-run ($dryRun = true).
     *
     * @param bool $dryRun
     * @return array{scanned: int, orphans_found: int, dry_run: bool, orphans: array<int, array<string, mixed>>}
     */
    public function reconcileOrphanProductImages(bool $dryRun = true): array
    {
        $disk = Storage::disk('public');
        $allFiles = $disk->allFiles('products');
        $orphans = [];

        foreach ($allFiles as $filePath) {
            $isReferenced = ProductImage::where('image_path', $filePath)->exists();

            if (!$isReferenced) {
                $fileSize = $disk->size($filePath);
                $orphanData = [
                    'file' => $filePath,
                    'size_bytes' => $fileSize,
                    'action' => $dryRun ? 'would_delete' : 'deleted',
                ];

                if (!$dryRun) {
                    if (ProductImage::where('image_path', $filePath)->doesntExist()) {
                        $disk->delete($filePath);
                    }
                }

                $orphans[] = $orphanData;
            }
        }

        return [
            'scanned' => count($allFiles),
            'orphans_found' => count($orphans),
            'dry_run' => $dryRun,
            'orphans' => $orphans,
        ];
    }
}
