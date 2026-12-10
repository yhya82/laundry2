<?php

namespace Tests\Feature;

use App\Models\ClothesCategory;
use App\Models\ClothingItem;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Clothing item photos: saved on the media disk (public when S3 isn't set
 * up), validated, never silently lost, and shown as the thumbnail in the
 * clothes list instead of the initial letter.
 */
class ClothingItemPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected ClothesCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $admin = User::factory()->create();
        $admin->syncRoles(['Admin']);
        $this->actingAs($admin);

        config(['filesystems.media_disk' => 'public']);
        Storage::fake('public');
        $this->category = ClothesCategory::create(['name' => 'Tops']);
    }

    public function test_a_photo_is_saved_and_shown_as_the_thumbnail_instead_of_the_letter(): void
    {
        $this->post(route('catalog.items.store'), [
            'clothes_category_id' => $this->category->id,
            'name' => 'Kaftan',
            'image' => UploadedFile::fake()->image('kaftan.jpg', 400, 400),
        ])->assertSessionHasNoErrors();

        $item = ClothingItem::where('name', 'Kaftan')->firstOrFail();
        $this->assertNotSame('0', $item->image_path);
        $this->assertStringStartsWith('clothing-items/', $item->image_path);
        Storage::disk('public')->assertExists($item->image_path);

        $this->get(route('catalog.categories'))
            ->assertOk()
            ->assertSee('storage/'.$item->image_path, false);
    }

    public function test_without_a_photo_the_letter_is_shown(): void
    {
        $this->category->clothingItems()->create(['name' => 'Wrapper']);

        $this->get(route('catalog.categories'))
            ->assertOk()
            ->assertDontSee('storage/clothing-items', false)
            ->assertSee('data-item-letter', false)->assertSeeInOrder(['data-item-letter', '>W</span>'], false);
    }

    public function test_an_old_broken_zero_path_shows_the_letter_not_a_broken_image(): void
    {
        $this->category->clothingItems()->create(['name' => 'Jean', 'image_path' => '0']);

        $this->get(route('catalog.categories'))
            ->assertOk()
            ->assertDontSee('storage/0', false)
            ->assertSee('data-item-letter', false)->assertSeeInOrder(['data-item-letter', '>J</span>'], false);
    }

    public function test_bad_files_are_refused_with_a_clear_message(): void
    {
        $cases = [
            'not an image' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'That file isn\'t an image'],
            'too big' => [UploadedFile::fake()->image('huge.jpg', 800, 800)->size(5000), 'too big'],
            'too small' => [UploadedFile::fake()->image('tiny.png', 10, 10), 'between 50 and 6000 pixels'],
            'gif' => [UploadedFile::fake()->image('anim.gif', 200, 200), 'JPG, PNG or WebP'],
        ];

        foreach ($cases as $label => [$file, $message]) {
            $response = $this->post(route('catalog.items.store'), [
                'clothes_category_id' => $this->category->id,
                'name' => 'Item '.$label,
                'image' => $file,
            ])->assertSessionHasErrors('image');

            $this->assertStringContainsString($message, session('errors')->first('image'), $label);
            $this->assertDatabaseMissing('clothing_items', ['name' => 'Item '.$label]);
        }
    }

    public function test_replacing_a_photo_deletes_the_old_file_only_after_the_new_one_is_saved(): void
    {
        $this->post(route('catalog.items.store'), [
            'clothes_category_id' => $this->category->id,
            'name' => 'Shirt',
            'image' => UploadedFile::fake()->image('one.jpg', 300, 300),
        ]);
        $item = ClothingItem::where('name', 'Shirt')->firstOrFail();
        $oldPath = $item->image_path;

        $this->put(route('catalog.categories.items.update', [$this->category, $item]), [
            'name' => 'Shirt',
            'image' => UploadedFile::fake()->image('two.png', 300, 300),
        ])->assertSessionHasNoErrors();

        $newPath = $item->fresh()->image_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_a_storage_failure_is_reported_instead_of_silently_losing_the_photo(): void
    {
        // S3 with no bucket: store() returns false rather than throwing.
        config(['filesystems.media_disk' => 's3', 'filesystems.disks.s3.bucket' => '', 'filesystems.disks.s3.throw' => false]);

        $this->post(route('catalog.items.store'), [
            'clothes_category_id' => $this->category->id,
            'name' => 'Lost',
            'image' => UploadedFile::fake()->image('lost.jpg', 300, 300),
        ])->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('clothing_items', ['name' => 'Lost']);
    }
}
