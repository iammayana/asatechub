<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportProductImageUrlRequest;
use App\Http\Requests\Admin\UploadProductImageRequest;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\SafeRemoteImageFetcherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductImageController extends Controller
{
    /**
     * Store one or more uploaded photographs under DEC-P2-10 constraints.
     */
    public function store(UploadProductImageRequest $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Collect uploaded files
        $files = [];
        if ($request->hasFile('images')) {
            $files = $request->file('images');
        } elseif ($request->hasFile('image')) {
            $files = [$request->file('image')];
        }

        if (empty($files)) {
            throw ValidationException::withMessages([
                'images' => ['Please select at least one valid image file to upload.'],
            ]);
        }

        $stagedPaths = [];

        try {
            DB::transaction(function () use ($product, $files, $request, &$stagedPaths) {
                // Pessimistic parent row lock guarantees serialization across concurrent uploads
                $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();

                $existingCount = $lockedProduct->images()->count();
                $newCount = count($files);

                if ($existingCount + $newCount > 8) {
                    throw ValidationException::withMessages([
                        'images' => ["Maximum limit of 8 photographs reached. Product currently has {$existingCount} photos; attempting to add {$newCount}."],
                    ]);
                }

                $hasPrimary = $lockedProduct->images()->where('is_primary', true)->exists();
                $currentMaxOrder = (int) $lockedProduct->images()->max('display_order');

                foreach ($files as $index => $file) {
                    // Stage file on public disk
                    $path = $file->store("products/{$lockedProduct->id}", 'public');
                    $stagedPaths[] = $path;

                    $currentMaxOrder++;
                    $isPrimary = false;

                    // Automatically assign primary to first photo if none exists
                    if (!$hasPrimary && $index === 0) {
                        $isPrimary = true;
                        $hasPrimary = true;
                    } elseif ($request->boolean('is_primary') && $index === 0) {
                        $lockedProduct->images()->update(['is_primary' => false]);
                        $isPrimary = true;
                        $hasPrimary = true;
                    }

                    $image = $lockedProduct->images()->create([
                        'image_path' => $path,
                        'alt_text' => $request->input('alt_text') ?: '',
                        'display_order' => $currentMaxOrder,
                        'is_primary' => $isPrimary,
                    ]);

                    AuditLog::create([
                        'user_id' => $request->user()->id,
                        'action' => 'product_image.uploaded',
                        'auditable_type' => Product::class,
                        'auditable_id' => $lockedProduct->id,
                        'new_values' => [
                            'image_id' => $image->id,
                            'source' => 'device',
                            'is_primary' => $isPrimary,
                        ],
                    ]);
                }
            });
        } catch (Throwable $e) {
            // Stage cleanup in catch block ensures no orphaned files if transaction aborts
            foreach ($stagedPaths as $path) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }

            throw $e;
        }

        return redirect()
            ->route('admin.products.edit', ['product' => $product->fresh()->slug, 'step' => 2])
            ->with('success', count($files) > 1 ? count($files) . ' photographs uploaded successfully.' : 'Photograph uploaded successfully.');
    }

    /**
     * Import a photograph directly from an HTTPS image URL (DEC-P2-10).
     */
    public function importUrl(
        ImportProductImageUrlRequest $request,
        Product $product,
        SafeRemoteImageFetcherService $imageFetcher
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $url = $request->validated('url');

        // Fetch and validate remote image securely
        $fetched = $imageFetcher->fetch($url);
        $tempPath = $fetched['temp_path'];
        $extension = $fetched['extension'];

        $stagedPath = null;

        try {
            DB::transaction(function () use ($product, $user, $tempPath, $extension, $url, &$stagedPath) {
                // Pessimistic parent row lock guarantees serialization across concurrent imports/uploads
                $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();

                $existingCount = $lockedProduct->images()->count();
                if ($existingCount >= 8) {
                    throw ValidationException::withMessages([
                        'url' => ['Maximum photo limit of 8 reached (DEC-P2-10). You cannot import additional photographs.'],
                    ]);
                }

                $filename = Str::random(40) . '.' . $extension;
                $directory = "products/{$lockedProduct->id}";
                $stagedPath = "{$directory}/{$filename}";

                // Store file content onto public storage disk
                $stream = fopen($tempPath, 'r');
                Storage::disk('public')->put($stagedPath, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }

                $hasPrimary = $lockedProduct->images()->where('is_primary', true)->exists();
                $currentMaxOrder = (int) $lockedProduct->images()->max('display_order');
                $isPrimary = !$hasPrimary; // Auto-designate as primary if product has no photos

                $image = $lockedProduct->images()->create([
                    'image_path' => $stagedPath,
                    'alt_text' => '',
                    'display_order' => $currentMaxOrder + 1,
                    'is_primary' => $isPrimary,
                ]);

                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'product_image.imported',
                    'auditable_type' => Product::class,
                    'auditable_id' => $lockedProduct->id,
                    'new_values' => [
                        'image_id' => $image->id,
                        'source' => 'url',
                        'source_url' => SafeRemoteImageFetcherService::sanitizeSourceUrl($url),
                        'is_primary' => $isPrimary,
                    ],
                ]);
            });
        } catch (Throwable $e) {
            // Clean up staged file if transaction failed
            if ($stagedPath !== null && Storage::disk('public')->exists($stagedPath)) {
                Storage::disk('public')->delete($stagedPath);
            }

            throw $e;
        } finally {
            // Always purge temporary download file
            if (file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }

        return redirect()
            ->route('admin.products.edit', ['product' => $product->fresh()->slug, 'step' => 2])
            ->with('success', 'Photograph successfully imported from URL.');
    }

    /**
     * Set designated image as primary photo for the product.
     */
    public function setPrimary(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        DB::transaction(function () use ($product, $image) {
            $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();
            $targetImage = $lockedProduct->images()->where('id', $image->id)->firstOrFail();

            $lockedProduct->images()->update(['is_primary' => false]);
            $targetImage->update(['is_primary' => true]);
        });

        return redirect()
            ->route('admin.products.edit', ['product' => $product->slug, 'step' => 2])
            ->with('success', 'Primary photograph updated.');
    }

    /**
     * Update alt text for an image.
     */
    public function update(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        $validated = $request->validate([
            'alt_text' => ['required', 'string', 'max:255'],
        ], [
            'alt_text.required' => 'Descriptive alt text is required for accessibility and publication checklist.',
        ]);

        DB::transaction(function () use ($product, $image, $validated) {
            $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();
            $targetImage = $lockedProduct->images()->where('id', $image->id)->firstOrFail();

            $targetImage->update(['alt_text' => trim($validated['alt_text'])]);
        });

        return redirect()
            ->route('admin.products.edit', ['product' => $product->slug, 'step' => 2])
            ->with('success', 'Photo alt text updated.');
    }

    /**
     * Reorder photos sequence.
     */
    public function reorder(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'image_ids' => ['required', 'array'],
            'image_ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($product, $request) {
            $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();
            $imageIds = $request->input('image_ids', []);

            foreach ($imageIds as $index => $id) {
                $lockedProduct->images()->where('id', $id)->update([
                    'display_order' => $index + 1,
                ]);
            }
        });

        return redirect()
            ->route('admin.products.edit', ['product' => $product->slug, 'step' => 2])
            ->with('success', 'Photograph display order updated.');
    }

    /**
     * Delete photo with commit-safe filesystem removal and automatic primary reassignment.
     */
    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        DB::transaction(function () use ($product, $image) {
            $lockedProduct = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();
            $targetImage = $lockedProduct->images()->where('id', $image->id)->firstOrFail();

            $wasPrimary = (bool) $targetImage->is_primary;
            $pathToDelete = $targetImage->image_path;

            $targetImage->delete();

            // If primary was deleted, promote lowest display_order sibling
            if ($wasPrimary) {
                $nextPrimary = $lockedProduct->images()->orderBy('display_order')->first();
                if ($nextPrimary) {
                    $nextPrimary->update(['is_primary' => true]);
                }
            }

            // Deferred physical deletion strictly via DB::afterCommit
            DB::afterCommit(function () use ($pathToDelete) {
                if ($pathToDelete && Storage::disk('public')->exists($pathToDelete)) {
                    Storage::disk('public')->delete($pathToDelete);
                }
            });
        });

        return redirect()
            ->route('admin.products.edit', ['product' => $product->slug, 'step' => 2])
            ->with('success', 'Photograph deleted successfully.');
    }
}
