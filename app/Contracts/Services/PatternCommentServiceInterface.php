<?php

namespace App\Contracts\Services;

use App\Models\Pattern;
use App\Models\User;
use App\Services\PatternImageExporter;
use GdImage;
use Illuminate\Support\Collection;

interface PatternCommentServiceInterface
{
    /**
     * Retrieves the discussion properties for a given pattern and viewer.
     *
     * @param Pattern $pattern The pattern instance for which to retrieve discussion properties.
     * @param int|null $viewerId The identifier of the viewer (user) or null if not logged in.
     * @return array An array containing the discussion properties for the specified pattern and viewer.
     */
    public function discussionProps(Pattern $pattern, ?int $viewerId): array;

    /**
     * Generates a diagram image for the specified pattern using the provided exporter.
     *
     * @param Pattern $pattern The pattern instance for which to generate the diagram.
     * @param PatternImageExporter $exporter The service responsible for rendering pattern images.
     * @return GdImage The generated diagram image for the specified pattern.
     */
    public function diagram(Pattern $pattern, PatternImageExporter $exporter): GdImage;

    /**
     * Retrieves the collection of comments for the specified pattern, optionally filtered by a timestamp.
     *
     * @param int $patternId The identifier of the pattern for which to retrieve comments.
     * @param int $after An optional timestamp to filter comments created after this time (default is 0).
     * @return Collection A collection of comments associated with the specified pattern, filtered by the provided timestamp.
     */
    public function comments(int $patternId, int $after = 0): Collection;

    /**
     * Stores a new comment for the specified pattern, user, and input data.
     *
     * @param Pattern $pattern The pattern instance for which to store the new comment.
     * @param User $user The user instance associated with the comment being stored.
     * @param array $input An associative array containing the input data for the new comment.
     * @return array An array containing information about the newly created comment.
     */
    public function store(Pattern $pattern, User $user, array $input): array;

    /**
     * Updates the specified comment for the given pattern.
     *
     * @param Pattern $pattern The pattern instance for which to update the comment.
     * @param User $user The user instance associated with the comment being updated.
     * @param int $commentId The identifier of the comment to update.
     * @param string $text The updated text for the comment.
     * @return array An array containing information about the updated comment.
     */
    public function update(Pattern $pattern, User $user, int $commentId, string $text): array;

    /**
     * Deletes the specified comment for the given pattern.
     *
     * @param Pattern $pattern The pattern instance for which to delete the comment.
     * @param User $user The user instance associated with the comment being deleted.
     * @param int $commentId The identifier of the comment to delete.
     * @return void
     */
    public function destroy(Pattern $pattern, User $user, int $commentId): void;

    /**
     * Sets the block status for the specified user regarding comments on the given pattern.
     *
     * @param Pattern $pattern The pattern instance for which to set the block status.
     * @param User $moderator The user instance representing the moderator performing the block action.
     * @param User $user The user instance for which to set the block status.
     * @param bool $blocked A boolean indicating whether to block (true) or unblock (false) the user from commenting on the pattern.
     * @return void
     */
    public function setBlock(Pattern $pattern, User $moderator, User $user, bool $blocked): void;
}
