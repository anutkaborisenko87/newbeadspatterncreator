<?php

namespace App\Services;

use App\Contracts\Services\PageServiceInterface;
use App\Contracts\Services\WebPageServiceInterface;
use App\Models\EditorDraft;
use App\Models\Pattern;
use App\Models\PatternCategory;

class WebPageService implements WebPageServiceInterface
{
    public function __construct(private PageServiceInterface $pageService) {}

    /**
     * Builds the page payload for the requested slug and prepares editor-related data when available.
     *
     * Resolves the home page when the slug is false, validates the requested slug, loads page data,
     * and aborts with a 404 response when the page cannot be accessed or found. When the page contains
     * the editor section, the returned props may include gallery publication metadata, private-copy
     * details, saved draft state, working draft state, revision data, and draft update URLs depending
     * on the authenticated user and provided saved draft.
     *
     * @param mixed $slug Page slug to load, or false to resolve the home page.
     * @param int|null $userId Authenticated user identifier, or null for a guest request.
     * @param Pattern|null $savedDraft Saved pattern draft to open in the editor.
     * @return array{props: array, private: bool} Page props and whether the response contains private editor data.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException When the slug is invalid, the page is missing, or the saved draft cannot be edited by the user.
     */
    public function getPage(mixed $slug, ?int $userId, ?Pattern $savedDraft = null): array
    {
        $slug = $slug === false ? 'home' : $slug;
        abort_unless(is_string($slug) && preg_match("/^[a-z0-9\-\/_]+$/i", $slug), 404);

        if ($savedDraft !== null) {
            abort_unless($savedDraft->canEditSavedDrawing($userId), 404);
        }

        $data = $this->pageService->getPageData($slug);
        abort_if($data === null, 404);
        $props = $data->toArray();

        $editor = in_array('editor_page_section', array_column($data->sections, 'slug'), true);
        $privateCopy = $savedDraft?->isPrivateCopy() ?? false;
        if ($editor && !$privateCopy) {
            $props['galleryPublication'] = ['labels' => __('main.gallery_publication')];
        }
        if (!$editor || $userId === null) {
            return ['props' => $props, 'private' => false];
        }

        if ($privateCopy) {
            $props['editorPrivateCopy'] = [
                ...__('main.private_copy_editor'),
                'returnUrl' => route('gallery.mine', absolute: false),
            ];
        } else {
            $props['galleryPublication'] += [
                'url' => route('editor-draft.publish', $savedDraft ? ['pattern' => $savedDraft] : [], absolute: false),
                'categories' => PatternCategory::with('translate')->get()
                    ->filter(fn ($category) => $category->translate)
                    ->map(fn ($category) => ['id' => $category->id, 'title' => $category->translate->title])
                    ->sortBy('title')->values(),
            ];
        }

        if ($savedDraft) {
            $original = !$privateCopy && isset($savedDraft->pattern_data['revisionOf'])
                ? Pattern::find($savedDraft->pattern_data['revisionOf']) : null;
            if ($original?->canRevise($userId)) {
                $props['galleryPublication']['revision'] = [
                    'title' => $original->title,
                    'description' => $original->description,
                    'category' => $original->category()->first()?->getKey(),
                    'shared' => (bool) $original->shared,
                    'subscribersOnly' => (bool) $original->subscribers_only,
                    'discardUrl' => route('editor-draft.destroy', ['pattern' => $savedDraft, 'returnToEditor' => 1], absolute: false),
                ];
            }
            $props['editorDraft'] = $savedDraft->editorSnapshot();
            $props['editorDraftUrl'] = route('editor-draft.saved.update', ['pattern' => $savedDraft], absolute: false);
            $props['editorSavedDraftId'] = $savedDraft->getKey();
            if (!$privateCopy) {
                $props['editorWorkingDraftUrl'] = route('editor-draft.update', absolute: false);
            }
        } else {
            $props['editorDraft'] = EditorDraft::find($userId)?->snapshot();
            $props['editorDraftUrl'] = route('editor-draft.update', absolute: false);
        }

        return ['props' => $props, 'private' => true];
    }
}
