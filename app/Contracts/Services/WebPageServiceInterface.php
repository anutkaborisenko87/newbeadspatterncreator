<?php

namespace App\Contracts\Services;

use App\Models\Pattern;

interface WebPageServiceInterface
{
    /**
     * Retrieves the page data for a pattern identified by the given slug.
     *
     * Uses the optional user ID to include user-specific context and may use a
     * saved draft pattern when available.
     *
     * @param mixed $slug The pattern slug or identifier used to resolve the page.
     * @param int|null $userId The ID of the current user, or null for a guest context.
     * @param Pattern|null $savedDraft An optional saved draft pattern to include in the page data.
     * @return array The resolved page data.
     */
    public function getPage(mixed $slug, ?int $userId, ?Pattern $savedDraft = null): array;
}
