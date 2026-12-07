<?php

namespace App\Models;

use App\Services\BlogPostSlug;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id', 'slug', 'publication_blocked', 'created_at', 'updated_at'])]
class BlogPost extends Model
{
    use Traits\HasPublicationAudience;

    protected $casts = [
        'subscribers_only' => 'boolean',
        'allow_download' => 'boolean',
        'allow_copy' => 'boolean'
    ];

    protected static function booted(): void
    {
        static::saving(function (self $post) {
            if (!$post->slug || $post->isDirty('title')) {
                $post->slug = BlogPostSlug::unique($post->getConnection(), $post->title, $post->getKey());
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publication_blocked', false)->whereRelation('user', 'blog_suspended', false);
    }

    public function isVisibleTo(?int $viewer): bool
    {
        return !$this->publication_blocked && !$this->user->blog_suspended && $this->audienceAllows($viewer);
    }

    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blog_likes');
    }

    public function blockedCommenters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blog_comment_blocks');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(BlogComment::class);
    }

    public function pattern(): BelongsTo
    {
        return $this->belongsTo(Pattern::class);
    }
}
