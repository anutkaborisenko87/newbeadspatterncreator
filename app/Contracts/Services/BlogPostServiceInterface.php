<?php

namespace App\Contracts\Services;

use App\Models\BlogComment;
use App\Models\BlogPost;

interface BlogPostServiceInterface
{
    /**
     * Records a like for the given blog post on behalf of the specified viewer.
     *
     * @param array $data Additional data required to process the like action.
     * @param int $viewer The identifier of the viewer performing the like action.
     * @param BlogPost $post The blog post being liked.
     *
     * @return void
     */
    public function like(array $data, int $viewer, BlogPost $post): void;

    /**
     * Adds a comment to the specified blog post on behalf of the viewer.
     *
     * @param array $data Additional data required to create the comment.
     * @param int $viewer The identifier of the viewer adding the comment.
     * @param BlogPost $post The blog post being commented on.
     *
     * @return BlogComment The newly created comment instance.
     */
    public function comment(array $data, int $viewer, BlogPost $post): BlogComment;

    /**
     * Blocks or unblocks a user from commenting on the specified blog post.
     *
     * @param array $data Additional data required to process the block action.
     * @param array $key The key identifying the user and blog post relationship.
     * @param BlogPost $post The blog post for which the block action is being performed.
     *
     * @return void
     */
    public function block(array $data, array $key, BlogPost $post): void;

}
