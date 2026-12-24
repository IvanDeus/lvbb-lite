<?php

namespace App\Services;

use App\Exceptions\PictureException;
use App\Models\Post;
use App\Models\PostImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PostPictureStore
{
    public function __construct(private readonly PostPictureResizer $resizer) {}

    /**
     * Decode and resize every upload, then check that the whole upload folder will stay within
     * the configured cap. Existing pictures selected for removal in the same request count as
     * freed bytes. Nothing is written until save() runs.
     *
     * @param  array<int, UploadedFile>  $uploads
     * @param  array<int, int|string>  $removeIds
     * @return array<int, array{bytes: string, extension: string, width: int, height: int}>
     */
    public function prepare(array $uploads, ?Post $post = null, array $removeIds = []): array
    {
        $prepared = [];

        foreach ($uploads as $upload) {
            $prepared[] = $this->resizer->normalize($upload);
        }

        $freed = 0;
        if ($post !== null && $removeIds !== []) {
            foreach ($this->removable($post, $removeIds) as $image) {
                $freed += $this->storedSize($image->name);
            }
        }

        $needed = array_sum(array_map(fn (array $picture): int => strlen($picture['bytes']), $prepared));

        if ($needed > 0 && $this->usedBytes() - $freed + $needed > (int) config('uploads.max_total_bytes')) {
            throw new PictureException('The upload folder is full.');
        }

        return $prepared;
    }

    /**
     * @param  array<int, array{bytes: string, extension: string, width: int, height: int}>  $prepared
     * @param  array<int, int|string>  $removeIds
     */
    public function save(Post $post, array $prepared, array $removeIds = []): void
    {
        foreach ($prepared as $picture) {
            $name = bin2hex(random_bytes(16)).'.'.$picture['extension'];

            Storage::disk('uploads')->put('posts/'.$name, $picture['bytes']);

            PostImage::create([
                'post_id' => $post->id,
                'name' => $name,
                'width' => $picture['width'],
                'height' => $picture['height'],
            ]);
        }

        if ($removeIds !== []) {
            foreach ($this->removable($post, $removeIds) as $image) {
                $image->delete();
            }
        }
    }

    /**
     * The pattern gates every unlink: only one of our own generated names is ever handed to the
     * disk, so a hand-edited row cannot name another file or a traversal path.
     */
    public function forget(string $name): void
    {
        if (preg_match(PostImage::NAME, $name) === 1) {
            Storage::disk('uploads')->delete('posts/'.$name);
        }
    }

    public function forgetPost(Post $post): void
    {
        foreach (PostImage::where('post_id', $post->id)->get() as $image) {
            $image->delete();
        }
    }

    /**
     * @param  array<int, int|string>  $removeIds
     */
    private function removable(Post $post, array $removeIds): Collection
    {
        $ids = array_values(array_filter(
            array_map('intval', $removeIds),
            fn (int $id): bool => $id > 0,
        ));

        if ($ids === []) {
            return collect();
        }

        return PostImage::where('post_id', $post->id)->whereIn('id', $ids)->get();
    }

    private function storedSize(string $name): int
    {
        if (preg_match(PostImage::NAME, $name) !== 1) {
            return 0;
        }

        $disk = Storage::disk('uploads');
        $path = 'posts/'.$name;

        return $disk->exists($path) ? (int) $disk->size($path) : 0;
    }

    private function usedBytes(): int
    {
        $disk = Storage::disk('uploads');
        $total = 0;

        foreach ($disk->allFiles() as $file) {
            $total += (int) $disk->size($file);
        }

        return $total;
    }
}
