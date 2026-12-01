<?php

namespace App\Http\Controllers;

use App\Contracts\Services\EditorDraftServiceInterface;
use App\Contracts\Services\PatternServiceInterface;
use App\Models\Pattern;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EditorDraftController extends Controller
{
    public function __construct(private EditorDraftServiceInterface $drafts) {}

    /**
     * Deletes the specified pattern for the given user.
     *
     * @param Request $request The HTTP request instance containing user information.
     * @param Pattern $pattern The pattern instance to delete.
     * @return RedirectResponse A redirect response to the previous page or editor page based on conditions.
     */
    public function destroy(Request $request, Pattern $pattern): RedirectResponse
    {
        $this->drafts->destroy($pattern, $request->user()->getKey());

        if ($request->boolean('returnToEditor') && isset($pattern->pattern_data['revisionOf'])) {
            return redirect()->route('page', ['slug' => 'editor'], 303);
        }

        return back(303);
    }

    /**
     * Starts a new editor draft from a saved pattern for the specified user with the provided input data.
     *
     * @param Request $request The HTTP request instance containing user information and input data.
     * @param Pattern $pattern The pattern instance from which to start the new draft.
     * @param PatternServiceInterface $patterns The service responsible for managing patterns.
     * @return RedirectResponse A redirect response to the editor page for the new draft.
     */
    public function startRevision(Request $request, Pattern $pattern, PatternServiceInterface $patterns): RedirectResponse
    {
        $draft = $patterns->getOrCreateRevisionDraft($pattern, $request->user()->getKey());

        return redirect()->route('editor-draft.edit', ['pattern' => $draft], 303);
    }

    /**
     * Updates the editor draft for the specified user with the provided input data.
     *
     * @param Request $request The HTTP request instance containing user information and input data.
     * @return JsonResponse A JSON response containing the version number of the updated draft.
     */
    public function update(Request $request): JsonResponse
    {
        $version = $this->drafts->update($request->user()->getKey(), $request->all());

        return response()->json(['version' => $version]);
    }

    /**
     * Archives the editor drafts for the specified user based on the provided input data.
     *
     * @param Request $request The HTTP request instance containing user information and input data.
     * @return JsonResponse A JSON response containing information about the archived drafts.
     */
    public function archive(Request $request): JsonResponse
    {
        return response()->json($this->drafts->archive($request->user()->getKey(), $request->all()));
    }

    /**
     * Starts a new editor draft from a saved pattern for the specified user with the provided input data.
     *
     * @param Request $request The HTTP request instance containing user information and input data.
     * @param Pattern $pattern The pattern instance from which to start the new draft.
     * @return JsonResponse A JSON response containing the editor URL for the new draft.
     */
    public function startFromSaved(Request $request, Pattern $pattern): JsonResponse
    {
        $this->drafts->startFromSaved($pattern, $request->user()->getKey(), $request->all());

        return response()->json(['editorUrl' => route('page', ['slug' => 'editor'], absolute: false)]);
    }

    /**
     * Updates a saved editor draft for the specified user with the provided input data.
     *
     * @param Request $request The HTTP request instance containing user information and input data.
     * @param Pattern $pattern The pattern instance representing the saved draft to update.
     * @return JsonResponse A JSON response containing the version number of the updated saved draft.
     */
    public function updateSaved(Request $request, Pattern $pattern): JsonResponse
    {
        $version = $this->drafts->updateSaved($pattern, $request->user()->getKey(), $request->all());

        return response()->json(['version' => $version]);
    }

    /**
     * Publishes the editor draft for the specified user with the provided input data.
     *
     * @param Request $request The HTTP request instance containing user information and input data.
     * @param string|null $pattern An optional pattern identifier for the draft being published.
     * @return JsonResponse A JSON response containing information about the published draft and editor URL.
     */
    public function publish(Request $request, ?string $pattern = null): JsonResponse
    {
        $input = $request->all();
        if ($request->hasFile('photo') && is_string($input['drawing'] ?? null)) {
            $input['drawing'] = json_decode($input['drawing'], true);
        }

        $workspace = $this->drafts->publish($request->user()->getKey(), $input, $pattern);

        return response()->json([
            'editorUrl' => route('page', ['slug' => 'editor'], absolute: false),
            'workspace' => $workspace,
        ]);
    }

    /**
     * Generates a preview of the specified pattern for the given user.
     *
     * @param Request $request The HTTP request instance containing user information.
     * @param Pattern $pattern The pattern instance for which to generate a preview.
     * @return StreamedResponse A streamed response containing the generated preview image.
     */
    public function preview(Request $request, Pattern $pattern): StreamedResponse
    {
        return $this->previewResponse($this->drafts->preview($pattern, $request->user()->getKey()));
    }

    /**
     * Generates a preview of the specified pattern for the given user, considering ownership.
     *
     * @param Pattern $pattern The pattern instance for which to generate a preview.
     * @param string|null $format An optional format specifier for the preview (e.g., image format).
     * @return StreamedResponse A streamed response containing the generated preview image.
     */
    public function publishedPreview(Pattern $pattern, ?string $format = null): StreamedResponse
    {
        return $this->previewResponse($this->drafts->publishedPreview($pattern, $format), $format === null ? null : $pattern);
    }

    /**
     * Generates a preview of the specified pattern for the given user, considering ownership.
     *
     * @param Request $request The HTTP request instance containing user information.
     * @param Pattern $pattern The pattern instance for which to generate a preview.
     * @param string|null $format An optional format specifier for the preview (e.g., image format).
     * @return StreamedResponse A streamed response containing the generated preview image.
     */
    public function ownedPreview(Request $request, Pattern $pattern, ?string $format = null): StreamedResponse
    {
        $preview = $this->drafts->ownedPreview($pattern, $request->user()->getKey(), $format);

        return $this->previewResponse($preview, $format === null ? null : $pattern);
    }

    /**
     * Prepares a streamed response for the generated preview image.
     *
     * @param array $preview An associative array containing information about the generated preview.
     * @param Pattern|null $download An optional pattern instance for download purposes.
     * @return StreamedResponse A streamed response containing the generated preview image.
     */
    private function previewResponse(array $preview, ?Pattern $download = null): StreamedResponse
    {
        $headers = [
            'Content-Type' => $preview['format'] === 'jpg' ? 'image/jpeg' : 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        return $download === null
            ? response()->stream($preview['writeImage'], 200, $headers)
            : response()->streamDownload($preview['writeImage'], 'pattern-' . $download->getKey() . '.' . $preview['format'], $headers);
    }
}
