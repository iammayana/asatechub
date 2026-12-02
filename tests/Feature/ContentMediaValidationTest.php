<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\Admin\UploadContentImageRequest;
use App\Models\ContentPage;
use App\Models\Role;
use App\Models\User;
use App\Services\ContentManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContentMediaValidationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeSales(): User
    {
        $role = Role::firstOrCreate(
            ['name' => Role::SALES],
            ['display_name' => 'Sales', 'description' => 'Sales role']
        );

        return User::create([
            'name' => 'Media Sales',
            'email' => 'media.sales.'.Str::lower(Str::random(6)).'@asatechub.test',
            'phone' => '08090000030',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_allowed_and_rejected_image_formats_and_size_caps(): void
    {
        $rules = (new UploadContentImageRequest)->rules();

        foreach (['sample.jpg', 'sample.png', 'sample.webp'] as $name) {
            $valid = Validator::make([
                'image' => UploadedFile::fake()->image($name, 200, 200)->size(2048),
                'alt_text' => 'SAMPLE — NOT REAL valid image alt',
            ], $rules);
            $this->assertFalse($valid->fails(), "Expected {$name} to pass validation.");
        }

        // Disguised SVG payload renamed as .jpg must fail image rule
        $disguisedSvg = UploadedFile::fake()->createWithContent('fake.jpg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $svgValidator = Validator::make(['image' => $disguisedSvg, 'alt_text' => 'Bad SVG'], $rules);
        $this->assertTrue($svgValidator->fails());

        // PDF rejected
        $pdfValidator = Validator::make([
            'image' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            'alt_text' => 'PDF',
        ], $rules);
        $this->assertTrue($pdfValidator->fails());

        // > 5120 KB rejected
        $oversizeValidator = Validator::make([
            'image' => UploadedFile::fake()->image('huge.png', 200, 200)->size(5125),
            'alt_text' => 'Too large',
        ], $rules);
        $this->assertTrue($oversizeValidator->fails());

        // Missing alt_text rejected
        $noAltValidator = Validator::make([
            'image' => UploadedFile::fake()->image('ok.png', 100, 100)->size(200),
            'alt_text' => '',
        ], $rules);
        $this->assertTrue($noAltValidator->fails());
    }

    public function test_entity_image_caps_primary_promotion_and_cleanup(): void
    {
        Storage::fake('public');
        $sales = $this->makeSales();
        $service = app(ContentManagementService::class);

        $page = $service->createPage($sales, [
            'type' => ContentPage::TYPE_ABOUT_SECTION,
            'title' => 'SAMPLE — NOT REAL Media Page',
            'body' => 'Body',
        ]);

        for ($i = 1; $i <= ContentManagementService::MAX_PAGE_IMAGES; $i++) {
            $img = $service->uploadPageImage($sales, $page, UploadedFile::fake()->image("p{$i}.jpg"), "Alt {$i}");
            Storage::disk('public')->assertExists($img->image_path);
        }

        try {
            $service->uploadPageImage($sales, $page, UploadedFile::fake()->image('extra.jpg'), 'Extra');
            $this->fail('Expected ValidationException exceeding page image cap.');
        } catch (ValidationException) {
            $this->assertCount(ContentManagementService::MAX_PAGE_IMAGES, $page->fresh()->images);
        }

        $project = $service->createProject($sales, [
            'title' => 'SAMPLE — NOT REAL Project Media',
            'description' => 'Description',
        ]);

        $uploaded = [];
        for ($i = 1; $i <= ContentManagementService::MAX_PROJECT_IMAGES; $i++) {
            $uploaded[] = $service->uploadProjectImage($sales, $project, UploadedFile::fake()->image("proj{$i}.png"), "Proj Alt {$i}");
        }

        $this->assertTrue($uploaded[0]->fresh()->is_primary);
        $this->assertFalse($uploaded[1]->fresh()->is_primary);

        try {
            $service->uploadProjectImage($sales, $project, UploadedFile::fake()->image('over.png'), 'Over');
            $this->fail('Expected ValidationException exceeding project image cap.');
        } catch (ValidationException) {
            $this->assertCount(ContentManagementService::MAX_PROJECT_IMAGES, $project->fresh()->images);
        }

        $deletedPath = $uploaded[0]->image_path;
        $service->deleteProjectImage($sales, $uploaded[0]);
        Storage::disk('public')->assertMissing($deletedPath);
        $this->assertTrue($uploaded[1]->fresh()->is_primary);
    }
}
