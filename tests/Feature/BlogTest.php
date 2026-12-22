<?php

namespace Tests\Feature;

use App\Filament\Resources\BlogReports\BlogReportResource;
use App\Filament\Resources\BlogReports\Pages\ListBlogReports;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LocaleMiddleware;
use App\Models\BlogPost;
use App\Models\BlogReport;
use App\Models\PageSection;
use App\Models\Pattern;
use App\Models\User;
use App\Notifications\BlogReportUpdate;
use App\Services\BlogModeration;
use App\Services\PageSectionsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([HandleInertiaRequests::class, LocaleMiddleware::class]);
        $this->withoutVite();
    }

    public function test_followers_only_articles_and_assets_lose_access_after_unfollowing(): void
    {
        $author = User::factory()->create(['login' => 'blog-author']);
        $reader = User::factory()->create(['login' => 'blog-reader']);
        $pattern = $this->pattern($author);
        $key = (string) Str::uuid();

        $this->actingAs($author)->post(route('blog.store'), [
            'title' => 'Beadwork', 'body' => "**Beads** ![photo](blog-image:$key) <script>alert(1)</script>",
            'subscribers_only' => true, 'pattern_id' => $pattern->id,
            'allow_download' => false, 'allow_copy' => false,
            'images' => [$key => UploadedFile::fake()->image('photo.png')->size(1)],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $post = BlogPost::sole();
        $urls = [route('blog.show', $post), route('blog.image', [$post, $key]), route('blog.pattern.preview', $post)];
        $this->actingAs($reader);
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => true])->assertRedirect();
        $this->get($urls[0], ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.article.html', fn (string $html) => str_contains($html, '<strong>Beads</strong>')
                && !str_contains($html, '<script>'));
        $this->get($urls[1])->assertOk()->assertHeader('Content-Type', 'image/png');
        $response = $this->get($urls[2])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertGreaterThan(300, getimagesizefromstring($response->streamedContent())[0]);
        $this->get(route('blog.pattern.download', $post))->assertNotFound();
        $this->post(route('blog.pattern.copy', $post))->assertNotFound();
        $this->get(route('blog.edit', $post))->assertForbidden();
        $this->post(route('blog.update', $post), [])->assertForbidden();

        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => false])->assertRedirect();
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_pattern_publication_and_blog_attachment_enforce_access_on_direct_urls(): void
    {
        $author = User::factory()->create(['login' => 'blog-author']);
        $reader = User::factory()->create(['login' => 'blog-reader']);
        $pattern = $this->pattern($author);
        $post = BlogPost::create([
            'user_id' => $author->id, 'pattern_id' => $pattern->id, 'title' => 'Public article', 'body' => 'Text',
            'subscribers_only' => false, 'allow_copy' => true, 'allow_download' => true,
        ]);

        $this->actingAs($author)->put(route('gallery.mine.publish', $pattern), ['subscribersOnly' => true])->assertRedirect();
        $this->actingAs($reader);
        $download = route('gallery.pattern.download', [$pattern, 'png']);
        $preview = route('gallery.pattern.preview', $pattern);
        $discussion = route('patterns.comments.show', encodeModelId($pattern->id));
        foreach ([$download, $preview, $discussion, route('blog.pattern.download', $post)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('gallery.pattern.copy', $pattern))->assertNotFound();
        $this->get(route('blog.show', $post))->assertOk();

        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => true])->assertRedirect();
        $this->get($download)->assertDownload();
        $this->get($preview)->assertOk();
        $this->get($discussion)->assertOk();
        $this->get(route('blog.pattern.download', $post))->assertDownload();
        $this->post(route('blog.pattern.copy', $post))->assertRedirect();
        $this->assertDatabaseHas('patterns', ['user_id' => $reader->id, 'copied_from_id' => $pattern->id]);
    }

    public function test_rich_articles_keep_inline_images_and_protect_cover_images(): void
    {
        $author = User::factory()->create(['login' => 'cover-author']);
        $reader = User::factory()->create(['login' => 'cover-reader']);
        $key = (string) Str::uuid();
        $fields = [
            'title' => 'Beaded flowers',
            'intro' => 'A short introduction',
            'body_format' => 'html',
            'body' => '<h2>Materials</h2><p><strong>Beads</strong></p>'
                .'<img src="/blog-inline/'.$key.'" onerror="alert(1)"><script>alert(1)</script>',
            'subscribers_only' => true,
            'allow_download' => false,
            'allow_copy' => false,
        ];

        $this->actingAs($author)->post(route('blog.store'), [
            ...$fields,
            'cover' => UploadedFile::fake()->image('cover.jpg'),
            'images' => [$key => UploadedFile::fake()->image('inside.png')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $post = BlogPost::sole();
        $coverUrl = route('blog.image', [$post, $post->cover_key], absolute: false);
        $imageUrl = route('blog.image', [$post, $key], absolute: false);
        $this->assertSame('A short introduction', $post->intro);
        $this->get(route('blog.show', $post), ['X-Inertia' => 'true'])
            ->assertJsonPath('props.article.cover', $coverUrl)
            ->assertJsonPath('props.article.html', fn (string $html) => str_contains($html, '<strong>Beads</strong>')
                && str_contains($html, $imageUrl) && !str_contains($html, 'alert'));
        $this->get(route('blog.index'), ['X-Inertia' => 'true'])
            ->assertJsonPath('props.posts.data.0.intro', $post->intro);

        $this->actingAs($reader)->get($coverUrl)->assertNotFound();
        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => true])->assertRedirect();
        $this->get($coverUrl)->assertOk();

        $this->actingAs($author)->post(route('blog.update', $post), [
            ...$fields,
            'body' => '<p>Updated</p><img src="'.$imageUrl.'" alt="Flowers">',
            'cover' => UploadedFile::fake()->image('replacement.webp'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($imageUrl)->assertOk();
        $this->get($coverUrl)->assertNotFound();

        $replacement = route('blog.image', [$post, $post->fresh()->cover_key]);
        $this->get($replacement)->assertOk();
        $this->post(route('blog.update', $post), [
            ...$fields,
            'body' => '<p>Updated text without an image.</p>',
            'remove_cover' => true,
        ])->assertSessionHasNoErrors();
        $this->get($imageUrl)->assertNotFound();
        $this->get($replacement)->assertNotFound();
        $this->assertNull($post->fresh()->cover_key);
    }

    public function test_article_likes_replies_and_comment_blocks_respect_article_access(): void
    {
        $author = User::factory()->create(['login' => 'engagement-author']);
        $reader = User::factory()->create(['login' => 'engagement-reader']);
        $post = BlogPost::create([
            'user_id' => $author->id, 'title' => 'Private post', 'body' => 'Text', 'subscribers_only' => true,
        ]);
        $other = BlogPost::create([
            'user_id' => $author->id, 'title' => 'Other post', 'body' => 'Text', 'subscribers_only' => false,
        ]);
        $like = route('blog.like', $post);
        $comment = route('blog.comment', $post);
        $block = route('blog.block', [$post, $reader]);
        $liked = route('blog.liked');
        $inertia = ['X-Inertia' => 'true'];

        $this->putJson($like, ['liked' => true])->assertUnauthorized();
        $this->actingAs($reader)->putJson($like, ['liked' => true])->assertNotFound();
        $this->postJson($comment, ['comment' => 'Hello'])->assertNotFound();
        $this->putJson($block, ['blocked' => true])->assertForbidden();
        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => true])->assertRedirect();

        $this->put($like, ['liked' => true])->assertRedirect();
        $this->put($like, ['liked' => true])->assertRedirect();
        $this->assertDatabaseCount('blog_likes', 1);
        $this->get($liked, $inertia)->assertJsonPath('props.posts.data.0.title', $post->title);
        $this->post($comment, ['comment' => 'First comment'])->assertRedirect();
        $parent = $post->comments()->sole();
        $this->postJson(route('blog.comment', $other), ['comment' => 'Invalid reply', 'parent_id' => $parent->id])
            ->assertNotFound();

        $this->actingAs($author)->post($comment, ['comment' => 'Reply', 'parent_id' => $parent->id])->assertRedirect();
        $this->get(route('blog.show', $post), $inertia)
            ->assertJsonPath('props.engagement.comments.data.0.parent.id', $parent->id)
            ->assertJsonPath('props.engagement.likes', 1);
        $this->put($block, ['blocked' => true])->assertRedirect();

        $this->actingAs($reader)->postJson($comment, ['comment' => 'Blocked reply', 'parent_id' => $parent->id])
            ->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->post(route('blog.comment', $other), ['comment' => 'Still allowed elsewhere'])->assertRedirect();
        $this->get(route('blog.show', $post), $inertia)
            ->assertJsonPath('props.engagement.commentUrl', null)->assertJsonPath('props.engagement.liked', true);

        $this->actingAs($author)->put($block, ['blocked' => false])->assertRedirect();
        $this->actingAs($reader)->post($comment, ['comment' => 'Allowed again'])->assertRedirect();
        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => false])->assertRedirect();
        $this->get($liked, $inertia)->assertJsonCount(0, 'props.posts.data');
        $this->put(route('blog.subscribe', encodeModelId($author->id)), ['following' => true])->assertRedirect();
        $this->put($like, ['liked' => false])->assertRedirect();
        $this->assertDatabaseCount('blog_likes', 0);
    }

    public function test_authors_cannot_like_their_own_articles(): void
    {
        $author = User::factory()->create(['login' => 'self-like-author']);
        $post = BlogPost::create([
            'user_id' => $author->id, 'title' => 'My post', 'body' => 'Text', 'subscribers_only' => false,
        ]);
        $this->actingAs($author)->putJson(route('blog.like', $post), ['liked' => true])->assertForbidden();
        $this->assertDatabaseCount('blog_likes', 0);

        $post->likes()->attach($author);
        $inertia = ['X-Inertia' => 'true'];
        $this->get(route('blog.show', $post), $inertia)
            ->assertJsonPath('props.engagement.likeUrl', null)
            ->assertJsonPath('props.engagement.liked', false)
            ->assertJsonPath('props.engagement.likes', 0)
            ->assertJsonPath('props.engagement.commentUrl', route('blog.comment', $post, absolute: false));
        $this->get(route('blog.liked'), $inertia)->assertJsonCount(0, 'props.posts.data');
    }

    public function test_blog_search_and_sort_keep_audience_and_list_filters(): void
    {
        $author = User::factory()->create(['login' => 'flower-maker']);
        $reader = User::factory()->create(['login' => 'filter-reader']);
        $fields = ['user_id' => $author->id, 'body' => 'Text', 'subscribers_only' => false];
        $first = BlogPost::create([...$fields, 'title' => 'Purple beads']);
        $second = BlogPost::create([...$fields, 'title' => 'Green beads', 'intro' => 'A 100% match']);
        BlogPost::create([...$fields, 'title' => 'Hidden beads', 'subscribers_only' => true]);
        $first->likes()->attach($reader);
        $second->likes()->attach($author);
        $second->comments()->create(['user_id' => $author->id, 'comment' => 'A comment']);
        $inertia = ['X-Inertia' => 'true'];

        $this->get(route('blog.index', ['q' => 'beads', 'sort' => 'newest']), $inertia)
            ->assertJsonCount(2, 'props.posts.data')->assertJsonPath('props.posts.data.0.title', $second->title);
        $this->get(route('blog.index', ['q' => 'beads', 'sort' => 'oldest']), $inertia)
            ->assertJsonPath('props.posts.data.0.title', $first->title);
        $this->get(route('blog.index', ['q' => 'flower-maker', 'sort' => 'likes']), $inertia)
            ->assertJsonCount(2, 'props.posts.data')->assertJsonPath('props.posts.data.0.title', $first->title);
        $this->get(route('blog.index', ['sort' => 'comments']), $inertia)
            ->assertJsonPath('props.posts.data.0.title', $second->title);
        $this->get(route('blog.author', [encodeModelId($author->id), 'q' => '%']), $inertia)
            ->assertJsonCount(1, 'props.posts.data')->assertJsonPath('props.posts.data.0.title', $second->title);
        $this->actingAs($reader)->get(route('blog.liked', ['q' => 'green']), $inertia)
            ->assertJsonCount(0, 'props.posts.data');
    }

    public function test_popular_blog_section_returns_the_four_most_liked_public_articles(): void
    {
        $author = User::factory()->create(['login' => 'popular-author']);
        $reader = User::factory()->create(['login' => 'popular-reader']);
        $suspended = User::factory()->create(['login' => 'suspended-author', 'blog_suspended' => true]);
        $fields = ['user_id' => $author->id, 'body' => 'Text', 'subscribers_only' => false];
        $cover = (string) Str::uuid();
        $popular = BlogPost::create([...$fields, 'title' => 'Popular', 'intro' => 'Intro', 'cover_key' => $cover]);
        $popular->likes()->attach($reader);

        $other = collect(range(1, 4))->map(
            fn (int $index) => BlogPost::create([...$fields, 'title' => "Article {$index}"])
        );
        $other->first()->likes()->attach($author);
        BlogPost::create([...$fields, 'title' => 'Private', 'subscribers_only' => true])->likes()->attach($reader);
        BlogPost::create([...$fields, 'title' => 'Suspended', 'user_id' => $suspended->id])->likes()->attach($reader);
        $blocked = BlogPost::create([...$fields, 'title' => 'Blocked']);
        $blocked->forceFill(['publication_blocked' => true])->save();
        $blocked->likes()->attach($reader);

        $section = new PageSection([
            'slug' => 'popular_blog_section',
            'validation_rules' => json_encode(config('page_sections.popular_blog_section.validation_rules')),
        ]);
        $section->setRelation('translate', null);
        $articles = (new PageSectionsService(collect([$section])))->getPageSections()->first()['articles'];

        $this->assertSame([$popular->id, $other[3]->id, $other[2]->id, $other[1]->id], array_column($articles, 'id'));
        $this->assertSame('Intro', $articles[0]['intro']);
        $this->assertSame(route('blog.image', [$popular, $cover], absolute: false), $articles[0]['cover']);
        $this->assertSame(route('blog.show', $popular, absolute: false), $articles[0]['url']);
        $this->assertSame(route('blog.author', encodeModelId($author->id), absolute: false), $articles[0]['author']['url']);
    }

    public function test_article_urls_use_unique_slugs_and_update_when_the_title_changes(): void
    {
        $author = User::factory()->create(['login' => 'slug-author']);
        $fields = [
            'title' => 'Схема 2', 'body' => 'Text', 'subscribers_only' => false,
            'allow_download' => false, 'allow_copy' => false,
        ];
        $created = $this->actingAs($author)->post(route('blog.store'), $fields);
        $first = BlogPost::sole();
        $created->assertRedirect(route('blog.show', $first));
        $this->post(route('blog.store'), $fields)->assertRedirect();
        $second = BlogPost::latest('id')->firstOrFail();
        $this->assertSame('skhema-2-2', $second->slug);

        $show = route('blog.show', $first);
        $edit = route('blog.edit', $first);
        $this->assertStringEndsWith('/blog/skhema-2', $show);
        $this->assertStringEndsWith('/blog/skhema-2/edit', $edit);
        $inertia = ['X-Inertia' => 'true'];
        $this->get($show, $inertia)->assertJsonPath('props.article.editUrl', route('blog.edit', $first, absolute: false));
        $this->get($edit, $inertia)->assertJsonPath('props.form.url', route('blog.update', $first, absolute: false));

        $this->post(route('blog.update', $second), [...$fields, 'body' => 'Updated text'])
            ->assertRedirect(route('blog.show', $second));
        $this->post(route('blog.update', $first), [...$fields, 'title' => 'Liked'])->assertRedirect();
        $this->assertSame('article-liked', $first->fresh()->slug);
        $this->get($show)->assertNotFound();
        $prefix = route('blog.index');
        $this->get($prefix.'/'.$first->id)->assertRedirect(route('blog.show', $first->fresh()));
        $this->get($prefix.'/'.$first->id.'/edit')->assertRedirect(route('blog.edit', $first->fresh()));
    }

    public function test_blog_reports_enable_separate_article_and_author_moderation(): void
    {
        Notification::fake();
        $author = User::factory()->create(['login' => 'reported-author']);
        $reader = User::factory()->create(['login' => 'blog-reporter']);
        $admin = User::factory()->create(['login' => 'blog-moderator'])->forceFill(['is_admin' => true]);
        $admin->save();
        $fields = ['user_id' => $author->id, 'body' => 'Article evidence', 'subscribers_only' => false];
        $post = BlogPost::create([...$fields, 'title' => 'Reported post']);
        $other = BlogPost::create([...$fields, 'title' => 'Another post']);
        $imageKey = (string) Str::uuid();
        DB::table('blog_images')->insert([
            'blog_post_id' => $post->id, 'key' => $imageKey, 'mime' => 'image/png', 'contents' => base64_encode('image'),
        ]);
        $image = route('blog.image', [$post, $imageKey]);
        $articleReport = route('blog.report.article', $post);
        $blogReport = route('blog.report.author', encodeModelId($author->id));
        $payload = ['topic' => 'spam', 'message' => 'Please review this content.'];
        $this->postJson($articleReport, $payload)->assertUnauthorized();
        $this->actingAs($author)->postJson($blogReport, $payload)->assertForbidden();
        $this->actingAs($reader)->postJson($articleReport, $payload)->assertNoContent();
        $this->postJson($articleReport, $payload)->assertUnprocessable();
        $this->postJson($blogReport, $payload)->assertNoContent();
        $this->get($image)->assertOk();

        $article = BlogReport::where('scope', 'article')->sole();
        $blog = BlogReport::where('scope', 'blog')->sole();
        $articleLink = route('blog.reported.article', $article);
        Notification::assertSentTo($author, BlogReportUpdate::class, fn (BlogReportUpdate $mail) =>
            $mail->event === 'received' && $mail->report->is($article) && $mail->queue === 'report-mail'
            && $mail->toMail($author)->actionUrl === $articleLink);
        Notification::assertSentTo($author, BlogReportUpdate::class, fn (BlogReportUpdate $mail) =>
            $mail->event === 'received' && $mail->report->is($blog)
            && $mail->toMail($author)->actionUrl === route('blog.author', encodeModelId($author->id)));
        Notification::assertNothingSentTo($reader);
        $this->get($articleLink)->assertNotFound();
        $this->actingAs($author)->get($articleLink)->assertRedirect(route('blog.show', $post));
        $this->assertStringContainsString('Article evidence', $article->article_text);
        $adminUrl = BlogReportResource::getUrl('index');
        $this->actingAs($reader)->get($adminUrl)->assertForbidden();
        $this->actingAs($admin)->get($adminUrl)->assertOk();
        Livewire::test(ListBlogReports::class)->assertCanSeeTableRecords([$article, $blog])
            ->callTableAction('review', $article, ['status' => 'upheld', 'decision' => 'Article violates the rules'])
            ->callTableAction('block', $article);
        $this->assertSame('upheld', $article->fresh()->status);
        $moderation = app(BlogModeration::class);
        $this->assertSame('Article violates the rules', $article->fresh()->decision);
        $moderation->review($admin, $article, 'dismissed', 'This must not replace the original decision');
        foreach ([$author, $reader] as $recipient) {
            Notification::assertSentTo($recipient, BlogReportUpdate::class, fn (BlogReportUpdate $mail) =>
                $mail->event === 'upheld' && $mail->report->is($article)
                && in_array('Article violates the rules', $mail->toMail($recipient)->introLines, true));
        }
        Notification::assertSentTo($author, BlogReportUpdate::class, fn (BlogReportUpdate $mail) =>
            $mail->event === 'blocked' && $mail->report->is($article));
        Notification::assertCount(5);
        $this->actingAs($author)->get($articleLink, ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('props.article.title', $post->title)
            ->assertJsonPath('props.article.moderationNotice', __('blog.article_hidden'));
        $this->actingAs($reader)->get(route('blog.show', $post))->assertNotFound();
        $this->get($image)->assertNotFound();
        $this->putJson(route('blog.like', $post), ['liked' => true])->assertNotFound();
        $this->get(route('blog.show', $other))->assertOk();
        $this->get(route('blog.index'), ['X-Inertia' => 'true'])->assertJsonCount(1, 'props.posts.data');

        $moderation->setBlocked($admin, $blog, true);
        $this->get(route('blog.show', $other))->assertNotFound();
        $this->actingAs($author->fresh())->get(route('blog.create'))->assertForbidden();
        $this->postJson(route('blog.store'), [])->assertForbidden();
        $this->postJson(route('blog.update', $other), [])->assertForbidden();

        $moderation->setBlocked($admin, $blog, false);
        $moderation->review($admin, $blog, 'dismissed', 'The blog report was not substantiated');
        foreach ([$author, $reader] as $recipient) {
            Notification::assertSentTo($recipient, BlogReportUpdate::class, fn (BlogReportUpdate $mail) =>
                $mail->event === 'dismissed' && $mail->report->is($blog)
                && in_array('The blog report was not substantiated', $mail->toMail($recipient)->introLines, true));
        }
        $this->actingAs($author->fresh())->get(route('blog.show', $other))->assertOk();
        $this->get(route('blog.show', $post))->assertNotFound();
        $moderation->setBlocked($admin, $article, false);
        $this->get(route('blog.show', $post))->assertOk();
    }

    public function test_author_blog_urls_use_signed_ids_and_redirect_old_links(): void
    {
        $author = User::factory()->create(['login' => 'encoded-blog-author']);
        $encoded = encodeModelId($author->id);
        $canonical = route('blog.author', ['author' => $encoded, 'q' => 'beads']);
        $legacy = route('blog.author', ['author' => $author->id, 'q' => 'beads']);
        $this->get($legacy)->assertRedirect($canonical);
        $this->get($canonical, ['X-Inertia' => 'true'])
            ->assertJsonPath('props.author.name', $author->login)
            ->assertJsonPath('props.author.url', route('blog.author', $encoded, absolute: false));

        $last = substr($encoded, -1) === '0' ? '1' : '0';
        $this->get(route('blog.author', substr($encoded, 0, -1).$last))->assertForbidden();
    }

    private function pattern(User $author): Pattern
    {
        return Pattern::create([
            'user_id' => $author->id, 'title' => 'Bracelet', 'published' => true, 'shared' => false,
            'pattern_data' => [
                'galleryPublicationId' => (string) Str::uuid(),
                'gridWidth' => 30, 'gridHeight' => 30, 'drawnCells' => ['10,10' => '#123456'],
                'view' => ['showBeadPreview' => true, 'offsetDirection' => 'horizontal'],
            ],
        ]);
    }
}
