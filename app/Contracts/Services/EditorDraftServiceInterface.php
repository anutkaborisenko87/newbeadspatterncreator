<?php

namespace App\Contracts\Services;

use App\Models\Pattern;

interface EditorDraftServiceInterface
{
    /**
     * Deletes the specified pattern for the given user.
     *
     * @param Pattern $pattern The pattern instance to delete.
     * @param int $userId The identifier of the user who owns or is associated with the pattern.
     * @return void
     */
    public function destroy(Pattern $pattern, int $userId): void;

    /**
     * Updates the editor draft for the specified user with the provided input data.
     *
     * @param int $userId The identifier of the user whose draft is being updated.
     * @param array $input An associative array containing the input data for the update.
     * @return int The version number of the updated draft.
     */
    public function update(int $userId, array $input): int;

    /**
     * Archives the editor drafts for the specified user based on the provided input data.
     *
     * @param int $userId The identifier of the user whose drafts are being archived.
     * @param array $input An associative array containing the input data for archiving.
     * @return array An associative array containing information about the archived drafts.
     */
    public function archive(int $userId, array $input): array;

    /**
     * Starts a new editor draft from a saved pattern for the specified user with the provided input data.
     *
     * @param Pattern $pattern The pattern instance from which to start the new draft.
     * @param int $userId The identifier of the user who is starting the new draft.
     * @param array $input An associative array containing the input data for starting the draft.
     * @return void
     */
    public function startFromSaved(Pattern $pattern, int $userId, array $input): void;

    /**
     * Updates a saved editor draft for the specified user with the provided input data.
     *
     * @param Pattern $pattern The pattern instance representing the saved draft to update.
     * @param int $userId The identifier of the user whose saved draft is being updated.
     * @param array $input An associative array containing the input data for the update.
     * @return int The version number of the updated saved draft.
     */
    public function updateSaved(Pattern $pattern, int $userId, array $input):
    int;

    /**
     * Publishes the editor draft for the specified user with the provided input data.
     *
     * @param int $userId The identifier of the user whose draft is being published.
     * @param array $input An associative array containing the input data for publishing.
     * @param string|null $draftId An optional identifier for a specific draft to publish.
     * @return array|null An associative array containing information about the published draft, or null if publishing failed.
     */
    public function publish(int $userId, array $input, ?string $draftId = null): ?array;

    /**
     * Generates a preview of the specified pattern for the given user.
     *
     * @param Pattern $pattern The pattern instance for which to generate a preview.
     * @param int $userId The identifier of the user requesting the preview.
     * @return array An associative array containing information about the generated preview.
     */
    public function preview(Pattern $pattern, int $userId): array;

    /**
     * Generates a preview of the published version of the specified pattern.
     *
     * @param Pattern $pattern The pattern instance for which to generate a preview.
     * @param string|null $format An optional format specifier for the preview (e.g., image format).
     * @return array An associative array containing information about the generated preview.
     */
    public function publishedPreview(Pattern $pattern, ?string $format = null): array;

    /**
     * Generates a preview of the specified pattern for the given user, considering ownership.
     *
     * @param Pattern $pattern The pattern instance for which to generate a preview.
     * @param int $userId The identifier of the user requesting the preview.
     * @param string|null $format An optional format specifier for the preview (e.g., image format).
     * @return array An associative array containing information about the generated preview.
     */
    public function ownedPreview(Pattern $pattern, int $userId, ?string $format = null): array;
}
