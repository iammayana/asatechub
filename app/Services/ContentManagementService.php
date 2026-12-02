<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ContentImage;
use App\Models\ContentPage;
use App\Models\Faq;
use App\Models\Project;
use App\Models\ProjectImage;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Domain service governing editorial pages, portfolio projects, FAQs, and attached media.
 */
class ContentManagementService
{
    public const MAX_PAGE_IMAGES = 4;

    public const MAX_PROJECT_IMAGES = 8;

    private function assertEditor(User $actor): void
    {
        if (! $actor->is_active || (! $actor->isOwner() && ! $actor->isSales())) {
            throw new AuthorizationException('Forbidden. Active Owner or Sales role required.');
        }
    }

    private function assertOwner(User $actor): void
    {
        if (! $actor->is_active || ! $actor->isOwner()) {
            throw new AuthorizationException('Forbidden. Active Owner role required for publication decisions.');
        }
    }

    private function assertCanEditRecord(User $actor, string $status): void
    {
        $this->assertEditor($actor);

        if ($actor->isSales() && $status === ContentPage::STATUS_PUBLISHED) {
            throw new AuthorizationException('Forbidden. Sales staff cannot modify an already published item directly.');
        }
    }

    private function requireRejectionReason(string $reason): string
    {
        $trimmed = trim($reason);
        if (mb_strlen($trimmed) < 5) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason must be at least 5 characters.'],
            ]);
        }

        return $trimmed;
    }

    private function resolveUniqueSlug(string $modelClass, ?string $rawSlug, string $fallbackTitle, ?int $ignoreId = null): string
    {
        $slug = Str::slug($rawSlug !== null && trim($rawSlug) !== '' ? $rawSlug : $fallbackTitle);
        if ($slug === '') {
            throw ValidationException::withMessages([
                'slug' => ['A valid URL slug could not be derived from the provided input.'],
            ]);
        }

        $query = $modelClass::query()->where('slug', $slug);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'slug' => ["The slug '{$slug}' is already in use."],
            ]);
        }

        return $slug;
    }

    private function transitionApproval(
        User $actor,
        Model $record,
        string $auditPrefix,
        string $targetAction,
        ?string $reason = null
    ): Model {
        if ($targetAction === 'submit') {
            $this->assertEditor($actor);
            if ($record->status !== ContentPage::STATUS_DRAFT) {
                throw new DomainException('Only draft items can be submitted for approval.');
            }
            $record->forceFill(['status' => ContentPage::STATUS_AWAITING_APPROVAL])->save();
            AuditLog::record("{$auditPrefix}.submitted_for_approval", $record, null, null, $actor->id);

            return $record->fresh();
        }

        if ($targetAction === 're_draft') {
            $this->assertEditor($actor);
            if (! in_array($record->status, [ContentPage::STATUS_REJECTED, ContentPage::STATUS_UNPUBLISHED], true)) {
                throw new DomainException('Only rejected or unpublished items can return to draft.');
            }
            $record->forceFill([
                'status' => ContentPage::STATUS_DRAFT,
                'rejection_reason' => null,
            ])->save();
            AuditLog::record("{$auditPrefix}.updated", $record, null, ['status' => ContentPage::STATUS_DRAFT], $actor->id);

            return $record->fresh();
        }

        $this->assertOwner($actor);

        if ($targetAction === 'publish') {
            if (! in_array($record->status, [ContentPage::STATUS_DRAFT, ContentPage::STATUS_AWAITING_APPROVAL, ContentPage::STATUS_UNPUBLISHED], true)) {
                throw new DomainException('Current status cannot transition directly to published.');
            }
            $record->forceFill([
                'status' => ContentPage::STATUS_PUBLISHED,
                'rejection_reason' => null,
                'approved_by' => $actor->id,
                'published_at' => now(),
            ])->save();
            AuditLog::record("{$auditPrefix}.published", $record, null, null, $actor->id);

            return $record->fresh();
        }

        if ($targetAction === 'reject') {
            if ($record->status !== ContentPage::STATUS_AWAITING_APPROVAL) {
                throw new DomainException('Only items awaiting approval can be rejected.');
            }
            $cleanReason = $this->requireRejectionReason($reason ?? '');
            $record->forceFill([
                'status' => ContentPage::STATUS_REJECTED,
                'rejection_reason' => $cleanReason,
            ])->save();
            AuditLog::record("{$auditPrefix}.rejected", $record, null, ['reason' => $cleanReason], $actor->id);

            return $record->fresh();
        }

        if ($targetAction === 'unpublish') {
            if ($record->status !== ContentPage::STATUS_PUBLISHED) {
                throw new DomainException('Only published items can be unpublished.');
            }
            $record->forceFill(['status' => ContentPage::STATUS_UNPUBLISHED])->save();
            AuditLog::record("{$auditPrefix}.unpublished", $record, null, null, $actor->id);

            return $record->fresh();
        }

        throw new DomainException("Unsupported transition action: {$targetAction}");
    }

    // ------------------------------------------------------------------
    // Content Pages
    // ------------------------------------------------------------------

    public function createPage(User $actor, array $data): ContentPage
    {
        $this->assertEditor($actor);
        if (! in_array($data['type'] ?? '', ContentPage::TYPES, true)) {
            throw ValidationException::withMessages(['type' => ['Invalid content page type.']]);
        }

        return DB::transaction(function () use ($actor, $data): ContentPage {
            $slug = $this->resolveUniqueSlug(ContentPage::class, $data['slug'] ?? null, (string) ($data['title'] ?? ''));

            $page = new ContentPage;
            $page->forceFill([
                'type' => $data['type'],
                'title' => trim((string) $data['title']),
                'slug' => $slug,
                'body' => $data['body'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'status' => ContentPage::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);
            $page->save();

            AuditLog::record('content.created', $page, null, ['type' => $page->type, 'slug' => $page->slug], $actor->id);

            return $page;
        });
    }

    public function updatePage(User $actor, ContentPage $page, array $data): ContentPage
    {
        $this->assertCanEditRecord($actor, $page->status);

        return DB::transaction(function () use ($actor, $page, $data): ContentPage {
            $title = trim((string) ($data['title'] ?? $page->title));
            $slug = array_key_exists('slug', $data)
                ? $this->resolveUniqueSlug(ContentPage::class, $data['slug'], $title, $page->id)
                : $page->slug;

            $page->forceFill([
                'title' => $title,
                'slug' => $slug,
                'body' => array_key_exists('body', $data) ? $data['body'] : $page->body,
                'meta_description' => array_key_exists('meta_description', $data) ? $data['meta_description'] : $page->meta_description,
                'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $page->sort_order,
            ])->save();

            AuditLog::record('content.updated', $page, null, ['slug' => $page->slug], $actor->id);

            return $page->fresh();
        });
    }

    public function submitPageForApproval(User $actor, ContentPage $page): ContentPage
    {
        $this->assertEditor($actor);
        if (trim((string) $page->title) === '' || trim((string) $page->body) === '') {
            throw ValidationException::withMessages(['body' => ['Title and body are required before submission.']]);
        }
        if ($page->images()->where(fn ($q) => $q->whereNull('alt_text')->orWhere('alt_text', ''))->exists()) {
            throw ValidationException::withMessages(['alt_text' => ['Every attached image requires non-empty alt text.']]);
        }

        /** @var ContentPage */
        return $this->transitionApproval($actor, $page, 'content', 'submit');
    }

    public function approveAndPublishPage(User $actor, ContentPage $page): ContentPage
    {
        /** @var ContentPage */
        return $this->transitionApproval($actor, $page, 'content', 'publish');
    }

    public function rejectPage(User $actor, ContentPage $page, string $reason): ContentPage
    {
        /** @var ContentPage */
        return $this->transitionApproval($actor, $page, 'content', 'reject', $reason);
    }

    public function unpublishPage(User $actor, ContentPage $page): ContentPage
    {
        /** @var ContentPage */
        return $this->transitionApproval($actor, $page, 'content', 'unpublish');
    }

    public function reDraftPage(User $actor, ContentPage $page): ContentPage
    {
        /** @var ContentPage */
        return $this->transitionApproval($actor, $page, 'content', 're_draft');
    }

    public function uploadPageImage(User $actor, ContentPage $page, UploadedFile $file, string $altText): ContentImage
    {
        $this->assertCanEditRecord($actor, $page->status);
        $cleanAlt = trim($altText);
        if ($cleanAlt === '') {
            throw ValidationException::withMessages(['alt_text' => ['Alt text is required.']]);
        }

        $stagedPath = null;

        try {
            return DB::transaction(function () use ($actor, $page, $file, $cleanAlt, &$stagedPath): ContentImage {
                $locked = ContentPage::where('id', $page->id)->lockForUpdate()->firstOrFail();
                if ($locked->images()->count() >= self::MAX_PAGE_IMAGES) {
                    throw ValidationException::withMessages([
                        'image' => ['Maximum limit of '.self::MAX_PAGE_IMAGES.' content images reached.'],
                    ]);
                }

                $stagedPath = $file->store("content/{$locked->id}", 'public');
                $nextOrder = (int) $locked->images()->max('display_order') + 1;

                $image = $locked->images()->create([
                    'image_path' => $stagedPath,
                    'alt_text' => $cleanAlt,
                    'display_order' => $nextOrder,
                ]);

                AuditLog::record('content.updated', $locked, null, ['image_added' => $image->id], $actor->id);

                return $image;
            });
        } catch (Throwable $e) {
            if ($stagedPath !== null && Storage::disk('public')->exists($stagedPath)) {
                Storage::disk('public')->delete($stagedPath);
            }
            throw $e;
        }
    }

    public function deletePageImage(User $actor, ContentImage $image): void
    {
        $page = $image->contentPage()->firstOrFail();
        $this->assertCanEditRecord($actor, $page->status);
        $path = $image->image_path;

        DB::transaction(function () use ($actor, $page, $image): void {
            $image->delete();
            AuditLog::record('content.updated', $page, null, ['image_removed' => $image->id], $actor->id);
        });

        if ($path !== '' && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function getPublishedPagesByType(string $type): Collection
    {
        return ContentPage::query()
            ->with('images')
            ->where('type', $type)
            ->published()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function findPublishedLegalPage(string $slug): ?ContentPage
    {
        return ContentPage::query()
            ->where('type', ContentPage::TYPE_LEGAL_PAGE)
            ->where('slug', $slug)
            ->published()
            ->first();
    }

    public function findPublishedBySlug(string $slug): ?ContentPage
    {
        return ContentPage::query()
            ->with('images')
            ->where('slug', $slug)
            ->published()
            ->first();
    }

    // ------------------------------------------------------------------
    // Projects
    // ------------------------------------------------------------------

    public function createProject(User $actor, array $data): Project
    {
        $this->assertEditor($actor);

        return DB::transaction(function () use ($actor, $data): Project {
            $slug = $this->resolveUniqueSlug(Project::class, $data['slug'] ?? null, (string) ($data['title'] ?? ''));

            $project = new Project;
            $project->forceFill([
                'title' => trim((string) $data['title']),
                'slug' => $slug,
                'description' => trim((string) $data['description']),
                'client_type' => $data['client_type'] ?? null,
                'scope_summary' => $data['scope_summary'] ?? null,
                'products_services_used' => $data['products_services_used'] ?? null,
                'outcome' => $data['outcome'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'status' => Project::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);
            $project->save();

            AuditLog::record('project.created', $project, null, ['slug' => $project->slug], $actor->id);

            return $project;
        });
    }

    public function updateProject(User $actor, Project $project, array $data): Project
    {
        $this->assertCanEditRecord($actor, $project->status);

        return DB::transaction(function () use ($actor, $project, $data): Project {
            $title = trim((string) ($data['title'] ?? $project->title));
            $slug = array_key_exists('slug', $data)
                ? $this->resolveUniqueSlug(Project::class, $data['slug'], $title, $project->id)
                : $project->slug;

            $project->forceFill([
                'title' => $title,
                'slug' => $slug,
                'description' => trim((string) ($data['description'] ?? $project->description)),
                'client_type' => array_key_exists('client_type', $data) ? $data['client_type'] : $project->client_type,
                'scope_summary' => array_key_exists('scope_summary', $data) ? $data['scope_summary'] : $project->scope_summary,
                'products_services_used' => array_key_exists('products_services_used', $data) ? $data['products_services_used'] : $project->products_services_used,
                'outcome' => array_key_exists('outcome', $data) ? $data['outcome'] : $project->outcome,
                'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $project->sort_order,
            ])->save();

            AuditLog::record('project.updated', $project, null, ['slug' => $project->slug], $actor->id);

            return $project->fresh();
        });
    }

    public function submitProjectForApproval(User $actor, Project $project): Project
    {
        $this->assertEditor($actor);
        if (trim((string) $project->title) === '' || trim((string) $project->description) === '') {
            throw ValidationException::withMessages(['description' => ['Title and description are required before submission.']]);
        }
        if ($project->images()->where(fn ($q) => $q->whereNull('alt_text')->orWhere('alt_text', ''))->exists()) {
            throw ValidationException::withMessages(['alt_text' => ['Every project image requires non-empty alt text.']]);
        }

        /** @var Project */
        return $this->transitionApproval($actor, $project, 'project', 'submit');
    }

    public function approveAndPublishProject(User $actor, Project $project): Project
    {
        /** @var Project */
        return $this->transitionApproval($actor, $project, 'project', 'publish');
    }

    public function rejectProject(User $actor, Project $project, string $reason): Project
    {
        /** @var Project */
        return $this->transitionApproval($actor, $project, 'project', 'reject', $reason);
    }

    public function unpublishProject(User $actor, Project $project): Project
    {
        /** @var Project */
        return $this->transitionApproval($actor, $project, 'project', 'unpublish');
    }

    public function reDraftProject(User $actor, Project $project): Project
    {
        /** @var Project */
        return $this->transitionApproval($actor, $project, 'project', 're_draft');
    }

    public function uploadProjectImage(User $actor, Project $project, UploadedFile $file, string $altText, bool $markPrimary = false): ProjectImage
    {
        $this->assertCanEditRecord($actor, $project->status);
        $cleanAlt = trim($altText);
        if ($cleanAlt === '') {
            throw ValidationException::withMessages(['alt_text' => ['Alt text is required.']]);
        }

        $stagedPath = null;

        try {
            return DB::transaction(function () use ($actor, $project, $file, $cleanAlt, $markPrimary, &$stagedPath): ProjectImage {
                $locked = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();
                if ($locked->images()->count() >= self::MAX_PROJECT_IMAGES) {
                    throw ValidationException::withMessages([
                        'image' => ['Maximum limit of '.self::MAX_PROJECT_IMAGES.' project images reached.'],
                    ]);
                }

                $hasPrimary = $locked->images()->where('is_primary', true)->exists();
                if ($markPrimary && $hasPrimary) {
                    $locked->images()->update(['is_primary' => false]);
                }

                $isPrimary = ! $hasPrimary || $markPrimary;
                $stagedPath = $file->store("projects/{$locked->id}", 'public');
                $nextOrder = (int) $locked->images()->max('display_order') + 1;

                $image = $locked->images()->create([
                    'image_path' => $stagedPath,
                    'alt_text' => $cleanAlt,
                    'display_order' => $nextOrder,
                    'is_primary' => $isPrimary,
                ]);

                AuditLog::record('project.updated', $locked, null, ['image_added' => $image->id, 'is_primary' => $isPrimary], $actor->id);

                return $image;
            });
        } catch (Throwable $e) {
            if ($stagedPath !== null && Storage::disk('public')->exists($stagedPath)) {
                Storage::disk('public')->delete($stagedPath);
            }
            throw $e;
        }
    }

    public function deleteProjectImage(User $actor, ProjectImage $image): void
    {
        $project = $image->project()->firstOrFail();
        $this->assertCanEditRecord($actor, $project->status);
        $path = $image->image_path;

        DB::transaction(function () use ($actor, $project, $image): void {
            $wasPrimary = $image->is_primary;
            $imageId = $image->id;
            $image->delete();

            if ($wasPrimary) {
                $replacement = $project->images()->orderBy('display_order')->orderBy('id')->first();
                if ($replacement !== null) {
                    $replacement->forceFill(['is_primary' => true])->save();
                }
            }

            AuditLog::record('project.updated', $project, null, ['image_removed' => $imageId], $actor->id);
        });

        if ($path !== '' && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function getPublishedProjects(): Collection
    {
        return Project::query()
            ->with('images')
            ->published()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function findPublishedProjectBySlug(string $slug): ?Project
    {
        return Project::query()
            ->with('images')
            ->where('slug', $slug)
            ->published()
            ->first();
    }

    // ------------------------------------------------------------------
    // FAQs
    // ------------------------------------------------------------------

    public function createFaq(User $actor, array $data): Faq
    {
        $this->assertEditor($actor);
        if (! in_array($data['category'] ?? '', Faq::CATEGORIES, true)) {
            throw ValidationException::withMessages(['category' => ['Invalid FAQ category.']]);
        }

        return DB::transaction(function () use ($actor, $data): Faq {
            $faq = new Faq;
            $faq->forceFill([
                'question' => trim((string) $data['question']),
                'answer' => trim((string) $data['answer']),
                'category' => $data['category'],
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'status' => Faq::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);
            $faq->save();

            AuditLog::record('faq.created', $faq, null, ['category' => $faq->category], $actor->id);

            return $faq;
        });
    }

    public function updateFaq(User $actor, Faq $faq, array $data): Faq
    {
        $this->assertCanEditRecord($actor, $faq->status);
        if (array_key_exists('category', $data) && ! in_array($data['category'], Faq::CATEGORIES, true)) {
            throw ValidationException::withMessages(['category' => ['Invalid FAQ category.']]);
        }

        return DB::transaction(function () use ($actor, $faq, $data): Faq {
            $faq->forceFill([
                'question' => trim((string) ($data['question'] ?? $faq->question)),
                'answer' => trim((string) ($data['answer'] ?? $faq->answer)),
                'category' => $data['category'] ?? $faq->category,
                'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $faq->sort_order,
            ])->save();

            AuditLog::record('faq.updated', $faq, null, ['category' => $faq->category], $actor->id);

            return $faq->fresh();
        });
    }

    public function submitFaqForApproval(User $actor, Faq $faq): Faq
    {
        $this->assertEditor($actor);
        if (trim((string) $faq->question) === '' || trim((string) $faq->answer) === '') {
            throw ValidationException::withMessages(['answer' => ['Question and answer are required before submission.']]);
        }

        /** @var Faq */
        return $this->transitionApproval($actor, $faq, 'faq', 'submit');
    }

    public function approveAndPublishFaq(User $actor, Faq $faq): Faq
    {
        /** @var Faq */
        return $this->transitionApproval($actor, $faq, 'faq', 'publish');
    }

    public function rejectFaq(User $actor, Faq $faq, string $reason): Faq
    {
        /** @var Faq */
        return $this->transitionApproval($actor, $faq, 'faq', 'reject', $reason);
    }

    public function unpublishFaq(User $actor, Faq $faq): Faq
    {
        /** @var Faq */
        return $this->transitionApproval($actor, $faq, 'faq', 'unpublish');
    }

    public function reDraftFaq(User $actor, Faq $faq): Faq
    {
        /** @var Faq */
        return $this->transitionApproval($actor, $faq, 'faq', 're_draft');
    }

    public function getPublishedFaqs(?string $category = null): Collection
    {
        $query = Faq::query()->published();
        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query->orderBy('sort_order')->orderBy('id')->get();
    }
}
