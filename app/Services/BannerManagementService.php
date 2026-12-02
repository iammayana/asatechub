<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Banner;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Domain service governing homepage banners, single-active concurrency invariant, and expiry.
 */
class BannerManagementService
{
    private function assertEditor(User $actor): void
    {
        if (! $actor->is_active || (! $actor->isOwner() && ! $actor->isSales())) {
            throw new AuthorizationException('Forbidden. Active Owner or Sales role required.');
        }
    }

    private function assertOwner(User $actor): void
    {
        if (! $actor->is_active || ! $actor->isOwner()) {
            throw new AuthorizationException('Forbidden. Active Owner role required for banner activation control.');
        }
    }

    private function validateDates(?string $startDate, ?string $expiryDate): void
    {
        if ($startDate !== null && $expiryDate !== null && $expiryDate < $startDate) {
            throw ValidationException::withMessages([
                'expiry_date' => ['Expiry date must be on or after the start date.'],
            ]);
        }
    }

    public function createBanner(User $actor, array $data, ?UploadedFile $image = null): Banner
    {
        $this->assertEditor($actor);

        $startDate = ! empty($data['start_date']) ? Carbon::parse($data['start_date'])->toDateString() : null;
        $expiryDate = ! empty($data['expiry_date']) ? Carbon::parse($data['expiry_date'])->toDateString() : null;
        $this->validateDates($startDate, $expiryDate);

        if ($image !== null && trim((string) ($data['image_alt_text'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'image_alt_text' => ['Image alt text is required when uploading a banner image.'],
            ]);
        }

        $stagedPath = null;

        try {
            return DB::transaction(function () use ($actor, $data, $startDate, $expiryDate, $image, &$stagedPath): Banner {
                $banner = new Banner;
                $banner->forceFill([
                    'headline' => trim((string) $data['headline']),
                    'subtext' => $data['subtext'] ?? null,
                    'button_text' => $data['button_text'] ?? null,
                    'button_link' => $data['button_link'] ?? null,
                    'image_alt_text' => trim((string) ($data['image_alt_text'] ?? '')),
                    'start_date' => $startDate,
                    'expiry_date' => $expiryDate,
                    'is_active' => false,
                    'created_by' => $actor->id,
                ]);
                $banner->save();

                if ($image !== null) {
                    $stagedPath = $image->store("banners/{$banner->id}", 'public');
                    $banner->forceFill(['image_path' => $stagedPath])->save();
                }

                AuditLog::record('banner.created', $banner, null, ['headline' => $banner->headline], $actor->id);

                return $banner->fresh();
            });
        } catch (Throwable $e) {
            if ($stagedPath !== null && Storage::disk('public')->exists($stagedPath)) {
                Storage::disk('public')->delete($stagedPath);
            }
            throw $e;
        }
    }

    public function updateBanner(User $actor, Banner $banner, array $data, ?UploadedFile $image = null): Banner
    {
        $this->assertEditor($actor);
        if ($actor->isSales() && $banner->is_active) {
            throw new AuthorizationException('Forbidden. Sales staff cannot modify a currently active banner.');
        }

        $startDate = array_key_exists('start_date', $data)
            ? (! empty($data['start_date']) ? Carbon::parse($data['start_date'])->toDateString() : null)
            : $banner->start_date?->toDateString();
        $expiryDate = array_key_exists('expiry_date', $data)
            ? (! empty($data['expiry_date']) ? Carbon::parse($data['expiry_date'])->toDateString() : null)
            : $banner->expiry_date?->toDateString();
        $this->validateDates($startDate, $expiryDate);

        if ($image !== null && trim((string) ($data['image_alt_text'] ?? $banner->image_alt_text)) === '') {
            throw ValidationException::withMessages([
                'image_alt_text' => ['Image alt text is required when uploading a banner image.'],
            ]);
        }

        $oldPath = $banner->image_path;
        $stagedPath = null;

        try {
            $updated = DB::transaction(function () use ($actor, $banner, $data, $startDate, $expiryDate, $image, &$stagedPath): Banner {
                $banner->forceFill([
                    'headline' => trim((string) ($data['headline'] ?? $banner->headline)),
                    'subtext' => array_key_exists('subtext', $data) ? $data['subtext'] : $banner->subtext,
                    'button_text' => array_key_exists('button_text', $data) ? $data['button_text'] : $banner->button_text,
                    'button_link' => array_key_exists('button_link', $data) ? $data['button_link'] : $banner->button_link,
                    'image_alt_text' => array_key_exists('image_alt_text', $data)
                        ? trim((string) ($data['image_alt_text'] ?? ''))
                        : $banner->image_alt_text,
                    'start_date' => $startDate,
                    'expiry_date' => $expiryDate,
                ]);

                if ($image !== null) {
                    $stagedPath = $image->store("banners/{$banner->id}", 'public');
                    $banner->forceFill(['image_path' => $stagedPath]);
                }

                $banner->save();
                AuditLog::record('banner.updated', $banner, null, ['headline' => $banner->headline], $actor->id);

                return $banner->fresh();
            });

            if ($stagedPath !== null && $oldPath !== null && $oldPath !== '' && $oldPath !== $stagedPath && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }

            return $updated;
        } catch (Throwable $e) {
            if ($stagedPath !== null && Storage::disk('public')->exists($stagedPath)) {
                Storage::disk('public')->delete($stagedPath);
            }
            throw $e;
        }
    }

    public function activate(User $actor, Banner $banner): Banner
    {
        $this->assertOwner($actor);

        $today = Carbon::today('Africa/Lagos')->toDateString();
        if ($banner->expiry_date !== null && $banner->expiry_date->toDateString() < $today) {
            throw ValidationException::withMessages([
                'expiry_date' => ['Cannot activate an already-expired banner. Update its expiry date first.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $banner): Banner {
            // Lock all banner rows in ascending ID order to serialize concurrent swaps cleanly
            // without InnoDB REPEATABLE READ snapshot misses against uq_banners_single_active.
            $allLocked = Banner::query()->orderBy('id')->lockForUpdate()->get();
            $target = $allLocked->firstWhere('id', $banner->id)
                ?? Banner::where('id', $banner->id)->lockForUpdate()->firstOrFail();

            foreach ($allLocked as $row) {
                if ($row->id !== $target->id && $row->is_active) {
                    $row->forceFill(['is_active' => false])->save();
                    AuditLog::record('banner.auto_deactivated', $row, null, ['replaced_by' => $target->id], $actor->id);
                }
            }

            $target->forceFill([
                'is_active' => true,
                'activated_by' => $actor->id,
                'activated_at' => now(),
            ])->save();

            AuditLog::record('banner.activated', $target, null, null, $actor->id);

            return $target->fresh();
        });
    }

    public function deactivate(User $actor, Banner $banner): Banner
    {
        $this->assertOwner($actor);

        return DB::transaction(function () use ($actor, $banner): Banner {
            $target = Banner::where('id', $banner->id)->lockForUpdate()->firstOrFail();
            if ($target->is_active) {
                $target->forceFill(['is_active' => false])->save();
                AuditLog::record('banner.deactivated', $target, null, null, $actor->id);
            }

            return $target->fresh();
        });
    }

    public function deactivateExpired(): int
    {
        $today = Carbon::today('Africa/Lagos')->toDateString();

        return DB::transaction(function () use ($today): int {
            $expired = Banner::query()
                ->where('is_active', true)
                ->whereNotNull('expiry_date')
                ->where('expiry_date', '<', $today)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($expired as $banner) {
                $banner->forceFill(['is_active' => false])->save();
                AuditLog::record('banner.auto_expired', $banner, null, ['expiry_date' => $banner->expiry_date?->toDateString()]);
            }

            return $expired->count();
        });
    }

    public function getActiveHomepageBanner(): ?Banner
    {
        return Banner::query()
            ->currentlyVisible(Carbon::today('Africa/Lagos'))
            ->first();
    }
}
