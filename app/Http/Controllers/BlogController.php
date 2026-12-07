<?php

namespace App\Http\Controllers;

use App\Contracts\Services\BlogContentServiceInterface;
use App\Http\Requests\SaveBlogPostRequest;
use App\Http\Requests\SubscribeRequest;
use App\Models\BlogPost;
use App\Models\BlogReport;
use App\Models\Pattern;
use App\Models\User;
use App\Services\PatternImageExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class BlogController extends Controller
{
    public function __construct(private BlogContentServiceInterface $content) {}

    /**
     * Displays the current user's blog page with their posts.
     *
     * @param Request $request The HTTP request instance.
     * @return Response The response containing the rendered blog page.
     */
    public function liked(Request $request): Response
    {
        return $this->index($request, likedOnly: true);
    }

    /**
     * Displays the blog page for a specific author.
     *
     * @param Request $request The HTTP request instance.
     * @param User|null $author The author whose blog posts are to be displayed.
     * @param bool $likedOnly
     * @return Response The response containing the rendered blog page for the author.
     */
    public function index(Request $request, ?User $author = null, bool $likedOnly = false): Response
    {
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $sort = $request->query('sort');
        $sort = in_array($sort, ['newest', 'oldest', 'likes', 'comments'], true) ? $sort : 'newest';
        $posts = $this->content->getPostsList($request->user()?->id, $author, $likedOnly, $search, $sort);

        return $this->page($request, [
            'posts' => $posts,
            'likedOnly' => $likedOnly,
            'filters' => ['url' => $request->getPathInfo(), 'q' => $search, 'sort' => $sort],
            'author' => $author ? $this->content->author($author,
                    $request->user()) :
                null,
        ]);
    }

    /**
     * Displays a specific blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $post The blog post to be displayed.
     * @return Response The response containing the rendered blog post page.
     */
    public function show(Request $request, BlogPost $post): Response
    {
        $viewer = $request->user()?->id;
        abort_unless($post->isVisibleTo($viewer), 404);
        $data = $this->content->getPostData($post, $request->user());
        return $this->page($request, $data);
    }

    /**
     * Displays the form for creating a new blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param User $legacyAuthor
     * @return RedirectResponse The response containing the rendered form for creating a new blog post.
     */
    public function redirectToAuthor(Request $request, User $legacyAuthor): RedirectResponse
    {
        return redirect()->route('blog.author', [
            'author' => encodeModelId($legacyAuthor->id),
            ...$request->only(['q', 'sort', 'page']),
        ]);
    }

    /**
     * Redirects to the article page for a specific blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $legacyPost The legacy blog post to be redirected to.
     * @return RedirectResponse The response redirecting to the article page for the specified blog post.
     */
    public function redirectToArticle(Request $request, BlogPost $legacyPost): RedirectResponse
    {
        abort_unless($legacyPost->isVisibleTo($request->user()?->id), 404);

        return redirect()->route('blog.show', $legacyPost)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Displays the reported article page for a specific blog report.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogReport $report The blog report for which to display the reported article page.
     * @return Response|RedirectResponse The response containing the rendered reported article page or a redirect response if the post is visible.
     */
    public function reportedArticle(Request $request, BlogReport $report): Response|RedirectResponse
    {
        $author = $request->user();
        abort_unless($report->scope === 'article' && (int) $report->author_id === $author->id, 404);
        $post = $report->post;
        if ($post?->isVisibleTo($author->id)) {
            return redirect()->route('blog.show', $post)->header('Cache-Control', 'private, no-store');
        }
        $data = $this->content->getReportedArticleData($report, $author);

        return $this->page($request, $data);
    }

    /**
     * Redirects to the blog post editor for a specific legacy blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $legacyPost The legacy blog post to be edited.
     * @return RedirectResponse The response redirecting to the blog post editor for the specified legacy blog post.
     */
    public function redirectToEditor(Request $request, BlogPost $legacyPost): RedirectResponse
    {
        abort_unless((int) $legacyPost->user_id === $request->user()->id, 403);
        abort_if($request->user()->blog_suspended || $legacyPost->publication_blocked, 403);

        return redirect()->route('blog.edit', $legacyPost)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Displays the form for creating or editing a blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost|null $post The blog post to be edited (if any).
     * @return Response The response containing the rendered form for creating or editing a blog post.
     */
    public function edit(Request $request, ?BlogPost $post = null): Response
    {
        $owner = $request->user()->id;
        abort_if($post && (int) $post->user_id !== $owner, 403);
        abort_if($request->user()->blog_suspended || $post?->publication_blocked, 403);
        $data = $this->content->getFormDataForEdit($owner, $post);

        return $this->page($request, $data);
    }

    /**
     * Saves a new or edited blog post.
     *
     * @param SaveBlogPostRequest $request The validated request containing the blog post data.
     * @param BlogPost|null $post The blog post to be updated (if any).
     * @return RedirectResponse A redirect response to the newly created or updated blog post.
     */
    public function save(SaveBlogPostRequest $request, ?BlogPost $post = null): RedirectResponse
    {
        $owner = $request->user()->id;
        $fields = $request->validated();
        $fields['body_format'] ??= 'markdown';
        if ($fields['body_format'] === 'html') {
            $fields['body'] = $this->content->normalizeHtml($fields['body'], $post);
            $text = html_entity_decode(strip_tags($fields['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('/\S/u', $text) && !str_contains($fields['body'], '<img ')) {
                throw ValidationException::withMessages(['body' => __('blog.body_required')]);
            }
        }

        $post = $this->content->savePostData($owner, $post, $fields);
        return redirect()->route('blog.show', $post, 303);
    }

    /**
     * Deletes a blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $post The blog post to be deleted.
     * @return RedirectResponse A redirect response to the author's blog page.
     */
    public function delete(Request $request, BlogPost $post): RedirectResponse
    {
        abort_unless((int) $post->user_id === $request->user()->id, 404);
        $post->delete();

        return redirect()->route('blog.author', encodeModelId($request->user()->id), 303);
    }

    /**
     * Handles the subscription or unsubscription of a user to an author's blog.
     *
     * @param SubscribeRequest $request The validated request containing the subscription data.
     * @param User $author The author to whom the user is subscribing or unsubscribing.
     * @return RedirectResponse A redirect response back to the author's blog page.
     */
    public function subscribe(SubscribeRequest $request, User $author): RedirectResponse
    {
        $this->content->subscribe($request->user(), $author, $request->boolean('following'));

        return back(303, [], route('blog.author', encodeModelId($author->id)));
    }

    /**
     * Retrieves and serves an image associated with a blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $post The blog post to which the image belongs.
     * @param string $key The unique key identifying the image.
     * @return Response The response containing the image data.
     */
    public function image(Request $request, BlogPost $post, string $key): Response
    {
        abort_unless($post->isVisibleTo($request->user()?->id), 404);
        $image = DB::table('blog_images')->where('blog_post_id', $post->id)->where('key', $key)->first();
        abort_unless($image, 404);

        return response(base64_decode($image->contents), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Previews the pattern associated with a blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $post The blog post whose pattern is to be previewed.
     * @param PatternImageExporter $exporter The service responsible for rendering the pattern image.
     * @return Response The response containing the rendered pattern image.
     */
    public function preview(Request $request, BlogPost $post, PatternImageExporter $exporter): Response
    {
        $pattern = $this->visibleAttachment($post, $request->user()?->id);
        abort_unless($pattern, 404);
        $image = $exporter->render($pattern->pattern_data, false, 'bottom_up', 'left_to_right');

        return response()->stream(fn () => imagepng($image), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Downloads the pattern associated with a blog post.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $post The blog post whose pattern is to be downloaded.
     * @param PatternDownloadController $downloads The service responsible for handling pattern downloads.
     * @return Response The response containing the downloaded pattern file.
     */
    public function download(Request $request, BlogPost $post, PatternDownloadController $downloads): Response
    {
        $pattern = $this->visibleAttachment($post, $request->user()?->id);
        abort_unless($pattern && $post->allow_download, 404);

        return $downloads->download($request, $pattern, 'png');
    }

    /**
     * Copies the pattern associated with a blog post to the current user's gallery.
     *
     * @param Request $request The HTTP request instance.
     * @param BlogPost $post The blog post whose pattern is to be copied.
     * @param GalleryController $gallery The service responsible for handling gallery operations.
     * @return RedirectResponse A redirect response to the newly copied pattern in the user's gallery.
     */
    public function copy(Request $request, BlogPost $post, GalleryController $gallery): RedirectResponse
    {
        $pattern = $this->visibleAttachment($post, $request->user()->id);
        abort_unless($pattern && $post->allow_copy, 404);

        return $gallery->copyPattern($request, $pattern, $post);
    }

    private function visibleAttachment(BlogPost $post, ?int $viewer): ?Pattern
    {
        if (!$post->pattern_id || !$post->isVisibleTo($viewer)) {
            return null;
        }

        $pattern = $post->pattern()->where('user_id', $post->user_id)->attachableToBlog()->forAudience($viewer)->first();

        return $pattern?->hasEditorDrawing() ? $pattern : null;
    }
    private function page(Request $request, array $props): Response
    {
        return Inertia::render('Blog', [
            ...$props,
            'reportLabels' => fn () => [...__('reports'), 'sent' => __('blog.report_sent')],
            'createUrl' => $request->user() && !$request->user()->blog_suspended ? route('blog.create', absolute: false) : null,
            'likedUrl' => $request->user() ? route('blog.liked', absolute: false) : null,
            'myBlogUrl' => $request->user() ? route('blog.author', encodeModelId($request->user()->id), absolute: false) : null,
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }
}
