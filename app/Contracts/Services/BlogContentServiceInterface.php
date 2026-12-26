<?php

namespace App\Contracts\Services;

use App\Models\BlogPost;
use App\Models\BlogReport;
use App\Models\User;

interface BlogContentServiceInterface
{
    /**
     * Normalizes the HTML content of a blog post.
     *
     * @param string $html The HTML content to be normalized.
     * @param BlogPost|null $post The blog post instance, if available.
     * @return string The normalized HTML content.
     */
    public function normalizeHtml(string $html, ?BlogPost $post): string;

    /**
     * Renders the content of a blog post.
     *
     * @param BlogPost $post The blog post instance to be rendered.
     * @return string The rendered content of the blog post.
     */
    public function render(BlogPost $post): string;

    /**
     * Extracts image keys from the given content based on the specified format.
     *
     * @param string $body The content body from which to extract image keys.
     * @param string $format The format of the content (e.g., 'html', 'markdown').
     * @return array An array of extracted image keys.
     */
    public function imageKeys(string $body, string $format): array;

    /**
     * Generates the URL for a specific image associated with a blog post.
     *
     * @param BlogPost $post The blog post instance.
     * @param string $key The unique key identifying the image.
     * @return string The URL of the specified image.
     */
    public function imageUrl(BlogPost $post, string $key): string;

    /**
     * Retrieves a list of blog posts based on the specified criteria.
     *
     * @param int|null $user The ID of the user for audience filtering.
     * @param User|null $author The author whose posts are to be retrieved.
     * @param bool $likedOnly Whether to retrieve only liked posts.
     * @param string $search Literal search term.
     * @param string $sort Ordering of the results.
     * @return mixed A paginated list of blog posts matching the criteria.
     */
    public function getPostsList(?int $user, ?User $author = null, bool $likedOnly = false,
        string $search = '', string $sort = 'newest'): mixed;

    /**
     * Retrieves a list of popular blog articles.
     *
     * @return array An array containing popular blog articles.
     */
    public function getPopularArticles(): array;

    /**
     * Retrieves detailed data for a specific blog post.
     *
     * @param BlogPost $post The blog post instance for which to retrieve data.
     * @param User|null $user The user requesting the data, if available.
     * @return array An array containing detailed data about the blog post.
     */
    public function getPostData(BlogPost $post, ?User $user): array;

    /**
     * Retrieves form data for editing a blog post.
     *
     * @param int $owner The ID of the owner of the blog post.
     * @param BlogPost|null $post The blog post instance to be edited, if available.
     * @return array An array containing form data for editing the blog post.
     */
    public function getFormDataForEdit(int $owner, ?BlogPost $post): array;

    /**
     * Saves the data of a new or existing blog post.
     *
     * @param int $owner The ID of the owner of the blog post.
     * @param BlogPost|null $post The blog post instance to be updated, if available.
     * @param array $fields An array of fields containing the data to be saved.
     * @return BlogPost The saved blog post instance.
     */
    public function savePostData(int $owner, ?BlogPost $post = null, array
    $fields): BlogPost;

    /**
     * Retrieves detailed information about a specific author.
     *
     * @param User $user
     * @param User $author The author instance for which to retrieve information.
     * @param bool $following
     * @return void An array containing detailed information about the author.
     */
    public function subscribe(User $user, User $author, bool $following): void;

    /**
     * Retrieves detailed information about a specific author.
     *
     * @param User $author The author instance for which to retrieve information.
     * @param User|null $requestUser The user making the request, if available.
     * @return array An array containing detailed information about the author.
     */
    public function author(User $author, ?User $requestUser): array;

    public function getReportedArticleData(BlogReport $report, ?User $author): array;
}
