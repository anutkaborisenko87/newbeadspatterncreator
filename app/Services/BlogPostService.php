<?php

namespace App\Services;

use App\Contracts\Services\BlogPostServiceInterface;
use App\Models\BlogComment;
use App\Models\BlogPost;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BlogPostService implements BlogPostServiceInterface
{
    /**
     * @inheritDoc
     */
    public function like(array $data, int $viewer, BlogPost $post): void
    {
        DB::transaction(function () use ($viewer, $data, $post) {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            abort_unless($post->isVisibleTo($viewer), 404);
            abort_if((int) $post->user_id === $viewer, 403);
            $key = ['blog_post_id' => $post->id, 'user_id' => $viewer];

            if ($data['liked']) {
                DB::table('blog_likes')->insertOrIgnore($key);
            } else {
                DB::table('blog_likes')->where($key)->delete();
            }
        });
    }

    /**
     * @inheritDoc
     */
    public function comment(array $data, int $viewer, BlogPost $post): BlogComment
    {
        return DB::transaction(function () use ($viewer, $data, $post) {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            abort_unless($post->isVisibleTo($viewer), 404);
            if ($post->blockedCommenters()->whereKey($viewer)->exists()) {
                throw ValidationException::withMessages(['comment' => __('blog.comment_blocked')]);
            }
            if (isset($data['parent_id'])) {
                $post->comments()->findOrFail($data['parent_id']);
            }

            return $post->comments()->create([...$data, 'user_id' => $viewer]);
        });
    }

    public function block(array $data, array $key, BlogPost $post): void
    {
        DB::transaction(function () use ($post, $key, $data) {
            BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            if ($data['blocked']) {
                DB::table('blog_comment_blocks')->insertOrIgnore($key);
            } else {
                DB::table('blog_comment_blocks')->where($key)->delete();
            }
        });
    }
}
