<?php

namespace App\Http\Controllers;

use App\Contracts\Services\PatternCommentServiceInterface;
use App\Http\Requests\PatternCommentFeedRequest;
use App\Http\Requests\SetPatternCommentBlockRequest;
use App\Http\Requests\StorePatternCommentRequest;
use App\Http\Requests\UpdatePatternCommentRequest;
use App\Models\Pattern;
use App\Models\User;
use App\Services\PatternImageExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatternCommentController extends Controller
{
    public function __construct(private PatternCommentServiceInterface $comments) {}

    /**
     * Displays the discussion page for the specified pattern.
     *
     * @param Pattern $discussionPattern The pattern instance for which to display the discussion page.
     * @return Response The Inertia response containing the discussion page data.
     */
    public function show(Pattern $discussionPattern): Response
    {
        return Inertia::render('PatternDiscussion', $this->comments->discussionProps($discussionPattern, auth()->id()));
    }

    /**
     * Displays the discussion page for the specified pattern in a modal.
     *
     * @param Pattern $discussionPattern The pattern instance for which to display the discussion page in a modal.
     * @param PatternImageExporter $exporter
     * @return StreamedResponse The Inertia response containing the discussion page data for the modal.
     */
    public function diagram(Pattern $discussionPattern, PatternImageExporter $exporter): StreamedResponse
    {
        $image = $this->comments->diagram($discussionPattern, $exporter);

        return response()->stream(fn () => imagepng($image), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Retrieves the feed of comments for the specified pattern.
     *
     * @param PatternCommentFeedRequest $request The HTTP request instance containing user information and input data.
     * @param Pattern $discussionPattern The pattern instance for which to retrieve the comment feed.
     * @return JsonResponse A JSON response containing the feed of comments.
     */
    public function feed(PatternCommentFeedRequest $request, Pattern $discussionPattern): JsonResponse
    {
        $comments = $this->comments->comments($discussionPattern->id, (int) $request->validated('after', 0));

        return response()->json(['comments' => $comments])->header('Cache-Control', 'no-store');
    }

    /**
     * Stores a new comment for the specified pattern.
     *
     * @param StorePatternCommentRequest $request The HTTP request instance containing user information and input data.
     * @param Pattern $discussionPattern The pattern instance for which to store the new comment.
     * @return JsonResponse A JSON response indicating successful creation of the comment.
     */
    public function store(StorePatternCommentRequest $request, Pattern $discussionPattern): JsonResponse
    {
        return response()->json($this->comments->store($discussionPattern, $request->user(), $request->validated()), 201);
    }

    /**
     * Updates the specified comment for the given pattern.
     *
     * @param UpdatePatternCommentRequest $request The HTTP request instance containing user information and input data.
     * @param Pattern $discussionPattern The pattern instance for which to update the comment.
     * @param int $commentId The identifier of the comment to update.
     * @return JsonResponse A JSON response indicating successful update of the comment.
     */
    public function update(UpdatePatternCommentRequest $request, Pattern $discussionPattern, int $commentId): JsonResponse
    {
        $payload = $this->comments->update($discussionPattern, $request->user(), $commentId, $request->validated('comment'));

        return response()->json($payload);
    }

    /**
     * Deletes the specified comment for the given pattern.
     *
     * @param Request $request The HTTP request instance containing user information.
     * @param Pattern $discussionPattern The pattern instance for which to delete the comment.
     * @param int $commentId The identifier of the comment to delete.
     * @return HttpResponse An HTTP response indicating successful deletion of the comment.
     */
    public function destroy(Request $request, Pattern $discussionPattern, int $commentId): HttpResponse
    {
        $this->comments->destroy($discussionPattern, $request->user(), $commentId);

        return response()->noContent();
    }

    /**
     * Sets the block status for the specified user regarding comments on the given pattern.
     *
     * @param SetPatternCommentBlockRequest $request The HTTP request instance containing user information and input data.
     * @param Pattern $discussionPattern The pattern instance for which to set the block status.
     * @param User $user The user instance for which to set the block status.
     * @return HttpResponse An HTTP response indicating successful update of the block status.
     */
    public function setBlock(SetPatternCommentBlockRequest $request, Pattern $discussionPattern, User $user): HttpResponse
    {
        $this->comments->setBlock($discussionPattern, $request->user(), $user, (bool) $request->validated('blocked'));

        return response()->noContent();
    }
}
