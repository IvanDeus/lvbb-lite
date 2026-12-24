<?php

namespace App\Models;

use App\Services\PostPictureStore;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['post_id', 'name', 'width', 'height'])]
class PostImage extends Model
{
    const UPDATED_AT = null;

    /** Guards every unlink: only a generated picture basename is ever addressed on disk. */
    public const NAME = '#^[0-9a-f]{32}\.(?:jpeg|png|webp)\z#';

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function url(): string
    {
        return route('post_picture', ['name' => $this->name], false);
    }

    protected static function booted(): void
    {
        static::deleting(function (PostImage $image): void {
            app(PostPictureStore::class)->forget((string) $image->name);
        });
    }
}
