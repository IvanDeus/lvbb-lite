<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostImage;
use App\Models\User;
use App\Services\PostPictureResizer;
use App\Services\PostPictureStore;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostPictureTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Without this every upload below would be written into the project's uploads/ folder.
        Storage::fake('uploads');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    public function test_the_upload_folder_defaults_to_the_project_and_caps_at_one_gigabyte(): void
    {
        $this->assertSame(base_path('uploads'), config('filesystems.disks.uploads.root'));
        $this->assertSame(1024 * 1024 * 1024, config('uploads.max_total_bytes'));
    }

    public function test_an_upload_is_scaled_into_400x300_and_rendered_on_the_post_and_index(): void
    {
        $author = User::factory()->create();
        $this->actingAs($author);

        $response = $this->submit('/post/new', ['title' => 'With picture'], [
            'images' => [$this->picture('wide.png', 1200, 600)],
        ]);

        $post = Post::firstWhere('title', 'With picture');
        $this->assertNotNull($post);
        $response->assertRedirect("/post/{$post->id}");

        $picture = $post->images()->sole();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', $picture->name);
        $this->assertSame([400, 200], [(int) $picture->width, (int) $picture->height]);
        $this->assertSame('/uploads/posts/'.$picture->name, $picture->url());

        $stored = Storage::disk('uploads')->get('posts/'.$picture->name);
        $this->assertNotNull($stored);
        [$width, $height, $type] = getimagesizefromstring($stored);
        $this->assertSame([400, 200, IMAGETYPE_PNG], [$width, $height, $type]);

        $this->get("/post/{$post->id}")
            ->assertOk()
            ->assertSee('src="'.$picture->url().'"', false)
            ->assertSee('width="400" height="200"', false);

        $this->get('/')
            ->assertOk()
            ->assertSee('src="'.$picture->url().'"', false);

        $served = $this->get($picture->url());
        $served->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeaderContains('Cache-Control', 'public')
            ->assertHeaderContains('Cache-Control', 'max-age=31536000')
            ->assertHeaderContains('Cache-Control', 'immutable');
        $this->assertSame($stored, $served->streamedContent());
    }

    public function test_pictures_keep_their_proportions_and_are_never_upscaled(): void
    {
        $this->actingAs(User::factory()->create())->post('/post/new', [
            'title' => 'Three shapes',
            'body' => 'Look at this.',
            'images' => [
                $this->picture('portrait.png', 300, 1200),
                $this->picture('small.png', 100, 50),
                $this->picture('square.png', 600, 600),
            ],
        ])->assertRedirect();

        $post = Post::firstWhere('title', 'Three shapes');
        $pictures = $post->images()->get();

        $this->assertSame(
            [[75, 300], [100, 50], [300, 300]],
            $pictures->map(fn (PostImage $picture) => [(int) $picture->width, (int) $picture->height])->all(),
        );

        foreach ($pictures as $picture) {
            $stored = Storage::disk('uploads')->get('posts/'.$picture->name);
            $this->assertNotNull($stored);
            [$width, $height] = getimagesizefromstring($stored);
            $this->assertSame([(int) $picture->width, (int) $picture->height], [$width, $height]);
        }
    }

    public function test_pictures_keep_their_format_and_transparency(): void
    {
        $clear = $this->image('clear.png', function (mixed $canvas, int $width, int $height): void {
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefill($canvas, 0, 0, $transparent);
        }, 800, 600, IMAGETYPE_PNG);

        $this->actingAs(User::factory()->create())->post('/post/new', [
            'title' => 'Three formats',
            'body' => 'Look at this.',
            'images' => [
                $clear,
                $this->picture('photo.jpg', 800, 600, IMAGETYPE_JPEG),
                $this->picture('graphic.webp', 800, 600, IMAGETYPE_WEBP),
            ],
        ])->assertRedirect();

        $post = Post::firstWhere('title', 'Three formats');
        $byExtension = $post->images()->get()->keyBy(fn (PostImage $picture) => pathinfo($picture->name, PATHINFO_EXTENSION));

        $this->assertSame(['jpeg', 'png', 'webp'], $byExtension->keys()->sort()->values()->all());

        $png = Storage::disk('uploads')->get('posts/'.$byExtension['png']->name);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($png)[2]);
        $canvas = imagecreatefromstring($png);
        $this->assertNotFalse($canvas);
        $corner = imagecolorsforindex($canvas, imagecolorat($canvas, 200, 150));
        imagedestroy($canvas);
        $this->assertSame(127, $corner['alpha']);

        $jpeg = Storage::disk('uploads')->get('posts/'.$byExtension['jpeg']->name);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($jpeg)[2]);

        $webp = Storage::disk('uploads')->get('posts/'.$byExtension['webp']->name);
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($webp)[2]);
    }

    public function test_corrupt_or_non_picture_uploads_are_rejected_and_write_nothing(): void
    {
        $author = User::factory()->create();

        $canvas = imagecreatetruecolor(120, 120);
        $brokenPath = tempnam(sys_get_temp_dir(), 'picture-test-');
        imagepng($canvas, $brokenPath);
        imagedestroy($canvas);
        file_put_contents($brokenPath, substr((string) file_get_contents($brokenPath), 0, 64));
        $this->tempFiles[] = $brokenPath;

        $cases = [
            'text' => [
                UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
                'images',
                PostPictureResizer::REJECTED,
            ],
            'gif' => [
                $this->picture('moving.gif', 100, 100, IMAGETYPE_GIF),
                'images',
                PostPictureResizer::REJECTED,
            ],
            'truncated' => [
                new UploadedFile($brokenPath, 'broken.png', null, null, true),
                'images',
                PostPictureResizer::REJECTED,
            ],
            'too large' => [
                UploadedFile::fake()->create('huge.png', PostPictureResizer::MAX_UPLOAD_KILOBYTES + 1, 'image/png'),
                'images.0',
                PostPictureResizer::TOO_LARGE,
            ],
        ];

        foreach ($cases as $label => [$file, $key, $message]) {
            $response = $this->actingAs($author)->post('/post/new', [
                'title' => 'Rejected '.$label,
                'body' => 'Look at this.',
                'images' => [$file],
            ]);
            $response->assertSessionHasErrors([$key => $message]);

            $this->assertDatabaseMissing('posts', ['title' => 'Rejected '.$label]);
            $this->assertSame([], Storage::disk('uploads')->allFiles());
        }
    }

    public function test_the_total_upload_limit_is_shared_by_the_folder(): void
    {
        $author = User::factory()->create();
        $this->actingAs($author);
        $limit = strlen(app(PostPictureResizer::class)->normalize($this->picture('sample.png'))['bytes']);
        config(['uploads.max_total_bytes' => $limit]);

        $this->submit('/post/new', ['title' => 'Too many at once'], [
            'images' => [$this->picture('first.png'), $this->picture('second.png')],
        ])->assertSessionHasErrors(['images' => 'The upload folder is full.']);
        $this->assertDatabaseMissing('posts', ['title' => 'Too many at once']);
        $this->assertSame([], Storage::disk('uploads')->allFiles());

        $this->submit('/post/new', ['title' => 'Fits exactly'], [
            'images' => [$this->picture('third.png')],
        ])->assertRedirect();
        $first = Post::firstWhere('title', 'Fits exactly');
        $this->assertNotNull($first);
        $this->assertCount(1, Storage::disk('uploads')->allFiles());

        $this->submit('/post/new', ['title' => 'One too many'], [
            'images' => [$this->picture('fourth.png')],
        ])->assertSessionHasErrors(['images' => 'The upload folder is full.']);
        $this->assertDatabaseMissing('posts', ['title' => 'One too many']);
        $this->assertCount(1, Storage::disk('uploads')->allFiles());

        $this->actingAs($author)->post("/post/{$first->id}/delete")->assertRedirect('/');
        $this->assertSame([], Storage::disk('uploads')->allFiles());

        $this->submit('/post/new', ['title' => 'Room again'], [
            'images' => [$this->picture('replacement.png')],
        ])->assertRedirect();
    }

    public function test_replacing_a_picture_at_the_limit_reuses_its_space(): void
    {
        $author = User::factory()->create();
        $this->actingAs($author);
        $limit = strlen(app(PostPictureResizer::class)->normalize($this->picture('sample.png'))['bytes']);
        config(['uploads.max_total_bytes' => $limit]);

        $this->submit('/post/new', ['title' => 'Original'], [
            'images' => [$this->picture('original.png')],
        ])->assertRedirect();
        $post = Post::firstWhere('title', 'Original');
        $original = $post->images()->sole();
        $this->assertCount(1, Storage::disk('uploads')->allFiles());

        $this->actingAs($author)->post("/post/{$post->id}/edit", [
            'title' => 'Original',
            'body' => 'Look at this.',
            'remove_images' => [$original->id],
            'images' => [$this->picture('replacement.png')],
        ])->assertRedirect("/post/{$post->id}");

        $this->assertDatabaseMissing('post_images', ['id' => $original->id]);
        Storage::disk('uploads')->assertMissing('posts/'.$original->name);
        $this->assertCount(1, Storage::disk('uploads')->allFiles());
        $this->assertNotSame($original->name, $post->images()->sole()->name);
    }

    public function test_editing_removes_only_the_selected_pictures_and_their_files(): void
    {
        $author = User::factory()->create();
        $this->actingAs($author);

        $this->submit('/post/new', ['title' => 'First post'], [
            'images' => [$this->picture('first.png')],
        ])->assertRedirect();
        $first = Post::firstWhere('title', 'First post');
        $firstPicture = $first->images()->sole();

        $this->submit('/post/new', ['title' => 'Second post'], [
            'images' => [$this->picture('second.png')],
        ])->assertRedirect();
        $second = Post::firstWhere('title', 'Second post');
        $secondPicture = $second->images()->sole();

        // A picture from another post is not removable through this post's form.
        $this->actingAs($author)->post("/post/{$first->id}/edit", [
            'title' => 'First post',
            'body' => 'Look at this.',
            'remove_images' => [$secondPicture->id],
        ])->assertRedirect("/post/{$first->id}");
        $this->assertDatabaseHas('post_images', ['id' => $secondPicture->id]);
        Storage::disk('uploads')->assertExists('posts/'.$secondPicture->name);

        $this->actingAs($author)->post("/post/{$first->id}/edit", [
            'title' => 'First post',
            'body' => 'Look at this.',
            'remove_images' => [$firstPicture->id],
            'images' => [$this->picture('replacement.png')],
        ])->assertRedirect("/post/{$first->id}");

        $this->assertDatabaseMissing('post_images', ['id' => $firstPicture->id]);
        Storage::disk('uploads')->assertMissing('posts/'.$firstPicture->name);
        Storage::disk('uploads')->assertExists('posts/'.$secondPicture->name);
        $this->assertSame(1, $first->images()->count());
        $this->assertNotSame($firstPicture->name, $first->images()->sole()->name);
    }

    public function test_deleting_a_post_takes_its_picture_files_with_it(): void
    {
        $author = User::factory()->create();
        $this->actingAs($author);

        $this->submit('/post/new', ['title' => 'Gone soon'], [
            'images' => [$this->picture('gone.png')],
        ])->assertRedirect();
        $post = Post::firstWhere('title', 'Gone soon');
        $picture = $post->images()->sole();
        Storage::disk('uploads')->assertExists('posts/'.$picture->name);

        $this->actingAs($author)->post("/post/{$post->id}/delete")->assertRedirect('/');

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('post_images', ['id' => $picture->id]);
        Storage::disk('uploads')->assertMissing('posts/'.$picture->name);
    }

    public function test_only_generated_picture_names_are_served_or_removed(): void
    {
        $author = User::factory()->create();
        $this->actingAs($author);

        $this->submit('/post/new', ['title' => 'Served'], [
            'images' => [$this->picture('served.png')],
        ])->assertRedirect();
        $picture = Post::firstWhere('title', 'Served')->images()->sole();
        Storage::disk('uploads')->put('posts/not-owned.png', 'not a generated name');

        foreach ([
            '/uploads/posts/not-a-name.png',
            '/uploads/posts/not-owned.png',
            '/uploads/posts/'.str_repeat('0', 32).'.png',
        ] as $path) {
            $this->get($path)->assertNotFound();
        }

        app(PostPictureStore::class)->forget('../config/app.php');
        Storage::disk('uploads')->assertExists('posts/'.$picture->name);
        $this->get($picture->url())->assertOk();
    }

    public function test_guests_cannot_upload_and_other_writers_cannot_change_pictures(): void
    {
        $before = Post::count();

        $this->post('/post/new', [
            'title' => 'Anonymous upload',
            'body' => 'Look at this.',
            'images' => [$this->picture('anonymous.png')],
        ])->assertRedirect('/login');
        $this->assertSame($before, Post::count());
        $this->assertSame([], Storage::disk('uploads')->allFiles());

        $author = User::factory()->create();
        $this->actingAs($author);
        $this->submit('/post/new', ['title' => 'Protected'], [
            'images' => [$this->picture('protected.png')],
        ])->assertRedirect();
        $post = Post::firstWhere('title', 'Protected');
        $picture = $post->images()->sole();
        $files = Storage::disk('uploads')->allFiles();

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post("/post/{$post->id}/edit", [
            'title' => 'Hijacked',
            'body' => 'Look at this.',
            'remove_images' => [$picture->id],
            'images' => [$this->picture('evil.png')],
        ])->assertRedirect("/post/{$post->id}");

        $this->assertSame('Protected', $post->fresh()->title);
        $this->assertDatabaseHas('post_images', ['id' => $picture->id]);
        $this->assertSame($files, Storage::disk('uploads')->allFiles());
    }

    public function test_the_post_form_offers_picture_upload_and_existing_picture_removal(): void
    {
        $author = User::factory()->create();

        $this->actingAs($author)->get('/post/new')
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('type="file" name="images[]"', false)
            ->assertSee('multiple', false)
            ->assertSee('400&times;300 px', false);

        $this->submit('/post/new', ['title' => 'Editable'], [
            'images' => [$this->picture('editable.png')],
        ])->assertRedirect();
        $post = Post::firstWhere('title', 'Editable');
        $picture = $post->images()->sole();

        $this->actingAs($author)->get("/post/{$post->id}/edit")
            ->assertOk()
            ->assertSee('src="'.$picture->url().'"', false)
            ->assertSee('name="remove_images[]"', false)
            ->assertSee('value="'.$picture->id.'"', false);
    }

    private function submit(string $uri, array $payload, array $files = [])
    {
        return $this->post($uri, array_merge([
            'title' => 'A picture post',
            'body' => 'Look at this.',
            'section_id' => '',
        ], $payload, $files));
    }

    private function picture(
        string $name = 'scene.png',
        int $width = 800,
        int $height = 600,
        int $type = IMAGETYPE_PNG,
    ): UploadedFile {
        return $this->image($name, function (mixed $canvas, int $width, int $height): void {
            $colour = imagecolorallocatealpha($canvas, 200, 30, 30, 0);
            imagefill($canvas, 0, 0, $colour);
        }, $width, $height, $type);
    }

    /**
     * UploadedFile::fake()->image() can only draw noise, so anything a test needs to assert about
     * pixels or alpha is painted with GD into a temp file instead.
     */
    private function image(string $name, Closure $paint, int $width, int $height, int $type): UploadedFile
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $paint($canvas, $width, $height);

        $path = tempnam(sys_get_temp_dir(), 'picture-test-');
        match ($type) {
            IMAGETYPE_PNG => imagepng($canvas, $path),
            IMAGETYPE_WEBP => imagewebp($canvas, $path),
            IMAGETYPE_GIF => imagegif($canvas, $path),
            default => imagejpeg($canvas, $path),
        };
        imagedestroy($canvas);

        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }
}
