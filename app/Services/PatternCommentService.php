<?php

namespace App\Services;

use App\Contracts\Services\PatternCommentServiceInterface;
use App\DTO\PatternGalleryDTO;
use App\Models\Comment;
use App\Models\Pattern;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatternCommentService implements PatternCommentServiceInterface
{
    /**
     * @inheritdoc
     */
    public function discussionProps(Pattern $pattern, ?int $viewerId): array
    {
        $encodedId = encodeModelId($pattern->id);
        $moderator = $viewerId !== null && $viewerId === (int) $pattern->user_id;
        return [
            'pattern' => PatternGalleryDTO::fromModel($pattern, includeCopyAction: true)->toArray(),
            'initialComments' => fn () => $this->comments($pattern->id),
            'moderator' => $moderator,
            'blockedCommenters' => fn () => $moderator ? $pattern->blockedCommenters()->orderBy('login')->get(['users.id', 'login'])->makeHidden('pivot') : [],
            'commentingBlocked' => fn () => $viewerId !== null && $pattern->blockedCommenters()->whereKey($viewerId)->exists(),
            'reportLabels' => __('reports'),
            'feedUrl' => route($pattern->subscribers_only ? 'patterns.comments.web-feed' : 'patterns.comments.feed', $encodedId, absolute: false),
            'pollComments' => (bool) $pattern->subscribers_only,
            'socketKey' => $pattern->subscribers_only ? null : config('broadcasting.connections.reverb.key'),
            'channel' => 'patterns.'.$encodedId.'.comments',
            'diagramUrl' => $pattern->hasEditorDrawing() ? route('patterns.comments.diagram', $encodedId, absolute: false) : null,
            'labels' => [...__('main.discussion'), 'copy' => __('main.author_gallery.copy')],
        ];
    }

    /**
     * @inheritdoc
     */
    public function diagram(Pattern $pattern, PatternImageExporter $exporter): \GdImage
    {
        abort_unless($pattern->isPubliclyShared() && $pattern->hasEditorDrawing(), 404);
        $drawing = $pattern->pattern_data;
        $view = $drawing['view'] ?? [];
        return $exporter->render($drawing, (bool) ($view['showDictation'] ?? false),
            ($view['bottomUp'] ?? true) ? 'bottom_up' : 'top_down',
            ($view['leftToRight'] ?? true) ? 'left_to_right' : 'right_to_left');
    }

    /**
     * @inheritdoc
     */
    public function comments(int $patternId, int $after = 0): Collection
    {
        return Comment::where('pattern_id', $patternId)->where('approved', true)->where('id', '>', $after)
            ->withExists(['replies as has_hidden_replies' => fn ($query) => $query->where('approved', false)])
            ->with('user:id,login')->orderBy('id')->get()->map(fn (Comment $comment) => $this->entry($comment));
    }

    /**
     * @inheritdoc
     */
    public function store(Pattern $pattern, User $user, array $input): array
    {
        abort_unless($pattern->isPubliclyShared(), 404);
        $comment = DB::transaction(function () use ($pattern, $user, $input) {
            Pattern::query()->publiclyShared()->forAudience(auth()->id())->select('id')->lockForUpdate()->findOrFail($pattern->id);
            $this->ensureCanComment($pattern, $user);
            $parent = $input['parent_id'] ?? null;
            if ($parent !== null && !$pattern->comments()->where('approved', true)->whereKey($parent)->exists()) {
                throw ValidationException::withMessages(['parent_id' => __('main.discussion.invalid_reply')]);
            }
            return $pattern->comments()->create([
                'comment' => $input['comment'],
                'parent_id' => $parent,
                'user_id' => $user->id,
                'approved' => true,
            ]);
        });
        $comment->setRelation('user', $user);
        $payload = ['comment' => $this->entry($comment)];
        $this->notify($pattern, 'comment.created', $payload);
        return $payload;
    }

    /**
     * @inheritdoc
     */
    public function update(Pattern $pattern, User $user, int $commentId, string $text): array
    {
        $comment = DB::transaction(function () use ($user, $pattern, $commentId, $text) {
            // Reply creation takes the same lock before inserting a child.
            Pattern::query()->publiclyShared()->forAudience(auth()->id())->select('id')->lockForUpdate()->findOrFail($pattern->id);
            $comment = $this->ownedComment($user, $pattern, $commentId);
            $this->ensureCanComment($pattern, $user);
            if ($comment->replies()->exists()) {
                throw ValidationException::withMessages(['comment' => __('main.discussion.edit_locked')]);
            }
            $comment->update(['comment' => $text]);
            return $comment;
        });
        $payload = ['comment' => $this->entry($comment)];
        $this->notify($pattern, 'comment.updated', $payload);
        return $payload;
    }

    /**
     * @inheritdoc
     */
    public function destroy(Pattern $pattern, User $user, int $commentId): void
    {
        $comment = $pattern->comments()->where('approved', true)->findOrFail($commentId);
        $viewer = (int) $user->id;
        abort_unless($viewer === (int) $comment->user_id || $viewer === (int) $pattern->user_id, 403);
        $comment->delete();
        $this->notify($pattern, 'comment.deleted', ['id' => $commentId]);
    }

    /**
     * @inheritdoc
     */
    public function setBlock(Pattern $pattern, User $moderator, User $user, bool $blocked): void
    {
        abort_unless((int) $pattern->user_id === (int) $moderator->id, 403);
        abort_if($user->is($moderator), 403);
        DB::transaction(function () use ($blocked, $pattern, $user) {
            Pattern::query()->publiclyShared()->forAudience(auth()->id())->lockForUpdate()->findOrFail($pattern->id);
            if ($blocked) {
                $pattern->blockedCommenters()->syncWithoutDetaching([$user->id]);
            } else {
                $pattern->blockedCommenters()->detach($user->id);
            }
        });
        $this->notify($pattern, 'permissions.changed');
    }

    private function ensureCanComment(Pattern $pattern, User $user): void
    {
        abort_if($pattern->blockedCommenters()->whereKey($user->id)->exists(), 403, __('main.discussion.blocked_notice'));
    }

    private function ownedComment(User $user, Pattern $pattern, int $id): Comment
    {
        $comment = $pattern->comments()->where('approved', true)->findOrFail($id);
        abort_unless((int) $comment->user_id === (int) $user->id, 403);
        return $comment;
    }

    private function notify(Pattern $pattern, string $event, array $payload = []): void
    {
        if (Pattern::whereKey($pattern->id)->where('subscribers_only', true)->exists()) {
            return;
        }

        // A delivery failure must not turn a committed comment into a failed submission.
        rescue(fn () => Broadcast::connection()->broadcast(
            ['patterns.'.encodeModelId($pattern->id).'.comments'], $event, $payload
        ));
    }

    private function entry(Comment $comment): array
    {
        return ['id' => $comment->id, 'parent_id' => $comment->parent_id, 'created_at' => $comment->created_at?->toISOString(),
            'has_hidden_replies' => (bool) $comment->has_hidden_replies,
            'author_id' => $comment->user_id, 'login' => $comment->user->login, 'text' => $comment->comment];
    }
}
