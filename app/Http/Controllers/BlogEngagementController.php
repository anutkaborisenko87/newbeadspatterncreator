<?php

namespace App\Http\Controllers;

use App\Contracts\Services\BlogPostServiceInterface;
use App\Http\Requests\BlogPostBlockRequest;
use App\Http\Requests\BlogPostLikesRequest;
use App\Http\Requests\StorePatternCommentRequest;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class BlogEngagementController extends Controller
{
    public function __construct(private BlogPostServiceInterface $blogPostService
    ) {}

    /**
     * Handles the like/unlike action for a blog post.
     *
     * @param BlogPostLikesRequest $request The request containing the like/unlike data.
     * @param BlogPost $post The blog post being liked or unliked.
     * @return RedirectResponse A redirect response back to the blog post page.
     */
    public function like(BlogPostLikesRequest $request, BlogPost $post): RedirectResponse
    {
        $this->blogPostService->like($request->validated(), $request->user()->id, $post);

        return back(303, [], route('blog.show', $post));
    }

    /**
     * Handles the comment action for a blog post.
     *
     * @param StorePatternCommentRequest $request The request containing the comment data.
     * @param BlogPost $post The blog post being commented on.
     * @return RedirectResponse A redirect response back to the blog post page.
     */
    public function comment(StorePatternCommentRequest $request, BlogPost $post): RedirectResponse
    {
        $comment = $this->blogPostService->comment($request->validated(), $request->user()->id, $post);

        return redirect()->route('blog.show', $post, 303)->withFragment('blog-comment-' . $comment->id);
    }

    /**
     * Handles the block action for a blog post.
     *
     * @param BlogPostBlockRequest $request The request containing the block data.
     * @param BlogPost $post The blog post being blocked.
     * @param User $user The user being blocked.
     * @return RedirectResponse A redirect response back to the blog post page.
     */
    public function block(BlogPostBlockRequest $request, BlogPost $post, User $user): RedirectResponse
    {
        $this->blogPostService->block(
            $request->validated(),
            ['blog_post_id' => $post->id, 'user_id' => $user->id],
            $post
        );

        return back(303, [], route('blog.show', $post));
    }
}
