<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Testimonial;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Domain service governing customer testimonial submission, consent capture, and Owner review.
 */
class TestimonialService
{
    private function assertOwner(User $actor): void
    {
        if (! $actor->is_active || ! $actor->isOwner()) {
            throw new AuthorizationException('Forbidden. Active Owner role required for testimonial moderation.');
        }
    }

    public function submit(User $actor, array $data): Testimonial
    {
        if (! $actor->is_active || ! $actor->isCustomer()) {
            throw new AuthorizationException('Forbidden. Only active customers may submit testimonials.');
        }

        $permissionAccepted = filter_var($data['permission_granted'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $permissionAccepted) {
            throw ValidationException::withMessages([
                'permission_granted' => ['Explicit publication consent is required before submitting a testimonial.'],
            ]);
        }

        $rating = $data['rating'] ?? null;
        if ($rating !== null && $rating !== '') {
            if (! is_numeric($rating) || (int) $rating != $rating || (int) $rating < 1 || (int) $rating > 5) {
                throw ValidationException::withMessages([
                    'rating' => ['Rating must be a whole number between 1 and 5.'],
                ]);
            }
            $rating = (int) $rating;
        } else {
            $rating = null;
        }

        return DB::transaction(function () use ($actor, $data, $rating): Testimonial {
            $testimonial = new Testimonial;
            $testimonial->forceFill([
                'user_id' => $actor->id,
                'display_name' => trim((string) $data['display_name']),
                'organisation' => isset($data['organisation']) && trim((string) $data['organisation']) !== ''
                    ? trim((string) $data['organisation'])
                    : null,
                'product_or_service' => trim((string) $data['product_or_service']),
                'testimonial_text' => trim((string) $data['testimonial_text']),
                'rating' => $rating,
                'has_permission' => true,
                'consent_text_version' => Testimonial::CONSENT_VERSION_V1,
                'consent_text_snapshot' => Testimonial::CONSENT_TEXT_V1,
                'permission_recorded_at' => now(),
                'status' => Testimonial::STATUS_AWAITING_APPROVAL,
            ]);
            $testimonial->save();

            AuditLog::record('testimonial.submitted', $testimonial, null, [
                'consent_text_version' => Testimonial::CONSENT_VERSION_V1,
                'permission_recorded_at' => $testimonial->permission_recorded_at?->toIso8601String(),
                'rating' => $rating,
            ], $actor->id);

            return $testimonial;
        });
    }

    public function approveAndPublish(User $actor, Testimonial $testimonial): Testimonial
    {
        $this->assertOwner($actor);

        if (! in_array($testimonial->status, [Testimonial::STATUS_AWAITING_APPROVAL, Testimonial::STATUS_UNPUBLISHED], true)) {
            throw new DomainException('Only awaiting-approval or unpublished testimonials may be published.');
        }

        if (! $testimonial->hasValidConsent()) {
            throw ValidationException::withMessages([
                'permission_granted' => ['Cannot publish testimonial without complete recorded customer consent evidence.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $testimonial): Testimonial {
            $testimonial->forceFill([
                'status' => Testimonial::STATUS_PUBLISHED,
                'rejection_reason' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'published_at' => now(),
            ])->save();

            AuditLog::record('testimonial.published', $testimonial, null, null, $actor->id);

            return $testimonial->fresh();
        });
    }

    public function reject(User $actor, Testimonial $testimonial, string $reason): Testimonial
    {
        $this->assertOwner($actor);

        if ($testimonial->status !== Testimonial::STATUS_AWAITING_APPROVAL) {
            throw new DomainException('Only testimonials awaiting approval can be rejected.');
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason must be at least 5 characters.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $testimonial, $cleanReason): Testimonial {
            $testimonial->forceFill([
                'status' => Testimonial::STATUS_REJECTED,
                'rejection_reason' => $cleanReason,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            AuditLog::record('testimonial.rejected', $testimonial, null, ['reason' => $cleanReason], $actor->id);

            return $testimonial->fresh();
        });
    }

    public function unpublish(User $actor, Testimonial $testimonial): Testimonial
    {
        $this->assertOwner($actor);

        if ($testimonial->status !== Testimonial::STATUS_PUBLISHED) {
            throw new DomainException('Only published testimonials can be unpublished.');
        }

        return DB::transaction(function () use ($actor, $testimonial): Testimonial {
            $testimonial->forceFill([
                'status' => Testimonial::STATUS_UNPUBLISHED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            AuditLog::record('testimonial.unpublished', $testimonial, null, null, $actor->id);

            return $testimonial->fresh();
        });
    }

    /**
     * Return privacy-safe DTOs for public rendering (no user_id, email, phone, or addresses).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getPublishedPublicTestimonials(): Collection
    {
        return Testimonial::query()
            ->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Testimonial $t): array => [
                'id' => $t->id,
                'display_name' => $t->display_name,
                'organisation' => $t->organisation,
                'product_or_service' => $t->product_or_service,
                'testimonial_text' => $t->testimonial_text,
                'rating' => $t->rating,
                'published_at' => $t->published_at?->toIso8601String(),
            ]);
    }
}
