<?php

namespace App\Services;

use App\Contracts\Services\BlogContentServiceInterface;
use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Models\BlogReport;
use App\Models\Pattern;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class BlogContentService implements BlogContentServiceInterface
{
    private const UUID = '([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})';

    /**
     * @inheritdoc
     */
    public function normalizeHtml(string $html, ?BlogPost $post): string
    {
        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(480_000)
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowMediaSchemes(['http', 'https'])
            ->allowElement('a', ['href', 'title'])
            ->allowElement('img', ['src', 'alt', 'title'])
            ->allowElement('ol', ['start']);

        foreach (['p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'em', 'u', 's', 'code', 'pre', 'hr', 'blockquote', 'ul', 'li'] as $element) {
            $config = $config->allowElement($element);
        }

        $html = (new HtmlSanitizer($config))->sanitize($html);
        if (!$post) {
            return $html;
        }

        $prefix = preg_quote(Str::beforeLast($this->imageUrl($post, 'key'), '/').'/', '~');

        return preg_replace('~(<img\b[^>]*?\s)src="'.$prefix.self::UUID.'"~', '$1src="/blog-inline/$2"', $html);
    }

    /**
     * @inheritdoc
     */
    public function render(BlogPost $post): string
    {
        if ($post->body_format === 'html') {
            return preg_replace_callback('~(<img\b[^>]*?\s)src="/blog-inline/'.self::UUID.'"~',
                fn ($match) => $match[1].'src="'.e($this->imageUrl($post, $match[2])).'"', $post->body);
        }

        $body = preg_replace_callback('~blog-image:'.self::UUID.'~',
            fn ($match) => $this->imageUrl($post, $match[1]), $post->body);

        return Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 30]);
    }

    /**
     * @inheritdoc
     */
    public function imageKeys(string $body, string $format): array
    {
        $pattern = $format === 'html'
            ? '~<img\b[^>]*?\ssrc="/blog-inline/'.self::UUID.'"~'
            : '~blog-image:'.self::UUID.'~';
        preg_match_all($pattern, $body, $matches);

        return array_unique($matches[1]);
    }

    /**
     * @inheritdoc
     */
    public function imageUrl(BlogPost $post, string $key): string
    {
        return route('blog.image', [$post, $key], absolute: false);
    }

    /**
     * @inheritdoc
     */
    public function getPostsList(?int $user, ?User $author = null, bool $likedOnly = false,
        string $search = '', string $sort = 'newest'): mixed
    {
        $ownBlog = $author && (int) $author->id === $user;
        $posts = BlogPost::query()->when(!$ownBlog, fn (Builder $query) => $query->published())->forAudience($user)
            ->when($author, fn (Builder $query) => $query->where('user_id', $author->id))
            ->when($likedOnly, fn (Builder $query) => $query->where('user_id', '!=', $user)
                ->whereHas('likes', fn (Builder $users) => $users->whereKey($user)))
            ->with('user:id,login,blog_suspended')
            ->select(['id', 'user_id', 'slug', 'title', 'intro', 'cover_key', 'subscribers_only', 'publication_blocked', 'created_at']);

        if ($search !== '') {
            $term = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $operator = $posts->getConnection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $posts->where(fn (Builder $query) => $query
                ->whereRaw("title $operator ? ESCAPE '!'", [$term])
                ->orWhereRaw("intro $operator ? ESCAPE '!'", [$term])
                ->orWhereHas('user', fn (Builder $authors) => $authors->whereRaw("login $operator ? ESCAPE '!'", [$term])));
        }

        match ($sort) {
            'likes' => $this->orderByLikes($posts),
            'comments' => $posts->withCount('comments')->orderByDesc('comments_count'),
            default => null,
        };
        $direction = $sort === 'oldest' ? 'asc' : 'desc';

        return $posts->orderBy('created_at', $direction)->orderBy('id', $direction)->paginate(12)
            ->appends(array_filter(['q' => $search, 'sort' => $sort], fn (string $value) => $value !== ''))
            ->through($this->listSummary(...));
    }

    public function getPopularArticles(): array
    {
        return $this->orderByLikes(BlogPost::query()->published()->forAudience(null)
            ->with('user:id,login,blog_suspended'))
            ->latest()->orderByDesc('id')->limit(4)->get()
            ->map($this->listSummary(...))->all();
    }

    private function orderByLikes(Builder $posts): Builder
    {
        return $posts->withCount(['likes' => fn (Builder $users) => $users
            ->whereColumn('users.id', '!=', 'blog_posts.user_id')])->orderByDesc('likes_count');
    }

    private function listSummary(BlogPost $post): array
    {
        return [
            ...$this->summary($post),
            'author' => [
                'name' => $post->user->login,
                'url' => route('blog.author', encodeModelId($post->user_id), absolute: false),
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    public function getPostData(BlogPost $post, ?User $user): array
    {
        $viewer = $user?->id;
        $isOwner = $viewer === (int) $post->user_id;
        $pattern = $this->visibleAttachment($post, $viewer);

        return [
            'engagement' => $this->engagement($post, $viewer, $isOwner),
            'article' => [
                ...$this->summary($post),
                'author' => $this->author($post->user, $user),
                'html' => $this->render($post),
                'reportUrl' => $viewer !== null && !$isOwner ? route('blog.report.article', $post, absolute: false) : null,
                'editUrl' => $isOwner ? route('blog.edit', $post, absolute: false) : null,
                'deleteUrl' => $isOwner ? route('blog.delete', $post, absolute: false) : null,
                'pattern' => $pattern ? [
                    'title' => $pattern->title,
                    'preview' => route('blog.pattern.preview', $post, absolute: false),
                    'download' => $post->allow_download ? route('blog.pattern.download', $post, absolute: false) : null,
                    'copy' => $post->allow_copy && $viewer !== null && !$isOwner
                        ? route('blog.pattern.copy', $post, absolute: false) : null,
                ] : null,
            ],
        ];
    }

    private function engagement(BlogPost $post, ?int $viewer, bool $isOwner): array
    {
        $blocked = $isOwner ? $post->blockedCommenters()->orderBy('login')->get(['users.id', 'users.login']) : collect();
        $viewerBlocked = $viewer !== null && !$isOwner && $post->blockedCommenters()->whereKey($viewer)->exists();
        $canLike = $viewer !== null && !$isOwner;

        return [
            'likes' => $post->likes()->where('users.id', '!=', $post->user_id)->count(),
            'liked' => $canLike && $post->likes()->whereKey($viewer)->exists(),
            'likeUrl' => $canLike ? route('blog.like', $post, absolute: false) : null,
            'commentUrl' => $viewer !== null && !$viewerBlocked ? route('blog.comment', $post, absolute: false) : null,
            'viewerBlocked' => $viewerBlocked,
            'blocked' => $blocked->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->login,
                'url' => route('blog.block', [$post, $user], absolute: false),
            ])->all(),
            'comments' => $post->comments()->with(['user:id,login', 'parent.user:id,login'])->latest('id')
                ->paginate(30, pageName: 'comments')->through(fn (BlogComment $comment) => [
                    'id' => $comment->id,
                    'name' => $comment->user->login,
                    'text' => $comment->comment,
                    'date' => $comment->created_at->toDateString(),
                    'parent' => $comment->parent ? ['id' => $comment->parent_id, 'name' => $comment->parent->user->login] : null,
                    'blockUrl' => $isOwner && (int) $comment->user_id !== $viewer && !$blocked->contains('id', $comment->user_id)
                        ? route('blog.block', [$post, $comment->user_id], absolute: false) : null,
                ]),
        ];
    }

    /**
     * @inheritdoc
     */
    public function author(User $author, ?User $requestUser): array
    {
        $viewer = $requestUser?->id;

        return [
            'name' => $author->login,
            'url' => route('blog.author', encodeModelId($author->id), absolute: false),
            'gallery' => route('gallery.author', encodeModelId($author->id), absolute: false),
            'suspended' => (bool) $author->blog_suspended,
            'reportUrl' => $viewer !== null && $viewer !== (int) $author->id && !$author->blog_suspended
                ? route('blog.report.author', encodeModelId($author->id), absolute: false) : null,
            'subscription' => !$author->blog_suspended && $viewer !== null && $viewer !== (int) $author->id ? [
                'url' => route('blog.subscribe', encodeModelId($author->id), absolute: false),
                'following' => DB::table('subscriptions')->where('subscriber_id', $viewer)
                    ->where('author_id', $author->id)->exists(),
            ] : null,
        ];
    }

    private function visibleAttachment(BlogPost $post, ?int $viewer): ?Pattern
    {
        if (!$post->pattern_id || !$post->isVisibleTo($viewer)) {
            return null;
        }

        $pattern = $post->pattern()->where('user_id', $post->user_id)->attachableToBlog()->forAudience($viewer)->first();

        return $pattern?->hasEditorDrawing() ? $pattern : null;
    }

    private function summary(BlogPost $post): array
    {
        $hidden = $post->publication_blocked || $post->user->blog_suspended;

        return [
            'id' => $post->id,
            'title' => $post->title,
            'intro' => $post->intro,
            'cover' => !$hidden && $post->cover_key ? $this->imageUrl($post, $post->cover_key) : null,
            'date' => $post->created_at->toDateString(),
            'subscribersOnly' => $post->subscribers_only,
            'url' => $hidden ? null : route('blog.show', $post, absolute: false),
        ];
    }

    /**
     * @inheritdoc
     */
    public function getFormDataForEdit(int $owner, ?BlogPost $post): array
    {
        return [
            'form' => [
                'url' => $post ? route('blog.update', $post, absolute: false) : route('blog.store', absolute: false),
                'article' => $post ? [
                    ...$post->only(['title', 'intro', 'subscribers_only', 'pattern_id', 'allow_download', 'allow_copy']),
                    'body' => $this->render($post),
                    'cover' => $post->cover_key ? $this->imageUrl($post, $post->cover_key) : null,
                ] : null,
                'patterns' => Pattern::query()->attachableToBlog()->where('user_id', $owner)->latest('id')
                    ->get(['id', 'title', 'pattern_data'])->filter->hasEditorDrawing()->values()
                    ->map->only(['id', 'title']),
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    public function savePostData(int $owner, ?BlogPost $post = null, array $fields): BlogPost
    {
        $keys = $this->imageKeys($fields['body'], $fields['body_format']);
        $uploads = array_intersect_key($fields['images'] ?? [], array_flip($keys));

        $save = function () use ($post, $owner, $fields, $keys, $uploads) {
            abort_if(User::query()->lockForUpdate()->findOrFail($owner)->blog_suspended, 403);
            $post = $post ? BlogPost::query()->lockForUpdate()->findOrFail($post->id) : new BlogPost;
            abort_if($post->publication_blocked, 403);
            $cover = $fields['cover'] ?? null;
            $post->cover_key = match (true) {
                $cover !== null => (string) Str::uuid(),
                !empty($fields['remove_cover']) => null,
                default => $post->cover_key,
            };
            $post->fill([
                ...collect($fields)->except(['images', 'cover', 'remove_cover'])->all(),
                'user_id' => $owner,
                'pattern_id' => $fields['pattern_id'] ?? null,
            ])->save();

            $images = DB::table('blog_images')->where('blog_post_id', $post->id);
            if ($post->cover_key) {
                $keys[] = $post->cover_key;
            }
            $images->whereNotIn('key', $keys)->delete();
            foreach ($uploads as $key => $image) {
                $this->storeImage($post, $key, $image);
            }
            if ($cover) {
                $this->storeImage($post, $post->cover_key, $cover);
            }

            return $post;
        };

        return retry(5, fn () => DB::transaction($save), when: fn ($error) =>
            $error instanceof UniqueConstraintViolationException
            && Str::contains($error->getMessage(), ['blog_posts_slug_unique', 'blog_posts.slug']));
    }

    private function storeImage(BlogPost $post, string $key, UploadedFile $image): void
    {
        DB::table('blog_images')->updateOrInsert(['blog_post_id' => $post->id, 'key' => $key], [
            'mime' => $image->getMimeType(),
            'contents' => base64_encode($image->get()),
        ]);
    }

    /**
     * @inheritdoc
     */
    public function subscribe(User $user, User $author, bool $following): void
    {
        $subscription = ['subscriber_id' => $user->id, 'author_id' => $author->id];
        if ($following) {
            DB::table('subscriptions')->insertOrIgnore($subscription);
        } else {
            DB::table('subscriptions')->where($subscription)->delete();
        }

    }

    public function getReportedArticleData(BlogReport $report, ?User $author): array
    {
        $post = $report->post;
        return [
            'article' => [
                'title' => $post?->title ?? $report->subject,
                'author' => $this->author($author, $author),
                'date' => ($post?->created_at ?? $report->created_at)->toDateString(),
                'subscribersOnly' => (bool) $post?->subscribers_only,
                'html' => nl2br(e($report->article_text ?? '')),
                'moderationNotice' => __($post ? 'blog.article_hidden' : 'blog.reported_article_deleted'),
            ],
        ];
    }
}
