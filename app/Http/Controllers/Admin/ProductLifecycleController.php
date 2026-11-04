<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\ProductAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductLifecycleController extends Controller
{
    public function __construct(
        protected ProductAdministrationService $productAdminService
    ) {}

    /**
     * Authorize and publish product to customer storefront (Owner only).
     */
    public function publish(Request $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->productAdminService->publish($user, $product);

        return redirect()
            ->back()
            ->with('success', "Product '{$product->name}' published successfully to the storefront.");
    }

    /**
     * Unpublish product, returning it to draft state (Owner only).
     */
    public function unpublish(Request $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->productAdminService->unpublish($user, $product);

        return redirect()
            ->back()
            ->with('success', "Product '{$product->name}' unpublished. It is no longer visible to customers.");
    }

    /**
     * Archive product, preserving historical orders and transactions (Owner only).
     */
    public function archive(Request $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->productAdminService->archive($user, $product);

        return redirect()
            ->back()
            ->with('success', "Product '{$product->name}' archived successfully.");
    }

    /**
     * Safely duplicate a product as a new draft (Owner or Sales).
     */
    public function duplicate(Request $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $duplicate = $this->productAdminService->duplicate($user, $product);

        // Replicate photographs to distinct storage paths
        foreach ($product->images as $img) {
            $oldPath = $img->image_path;
            $extension = pathinfo($oldPath, PATHINFO_EXTENSION);
            $newPath = "products/{$duplicate->id}/" . Str::random(40) . ".{$extension}";

            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->copy($oldPath, $newPath);
                ProductImage::create([
                    'product_id' => $duplicate->id,
                    'image_path' => $newPath,
                    'alt_text' => $img->alt_text,
                    'display_order' => $img->display_order,
                    'is_primary' => $img->is_primary,
                ]);
            }
        }

        return redirect()
            ->route('admin.products.edit', ['product' => $duplicate->slug, 'step' => 1])
            ->with('success', "Product duplicated as draft '{$duplicate->name}'. You may now review and update details.");
    }

    /**
     * Permanently delete a product if zero historical orders/movements exist (Owner only).
     */
    public function destroy(Request $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $productId = $product->id;
        $productName = $product->name;

        $this->productAdminService->delete($user, $product);

        // Commit-safe directory removal
        DB::afterCommit(function () use ($productId) {
            Storage::disk('public')->deleteDirectory("products/{$productId}");
        });

        return redirect()
            ->route('admin.products')
            ->with('success', "Product '{$productName}' deleted permanently.");
    }
}
