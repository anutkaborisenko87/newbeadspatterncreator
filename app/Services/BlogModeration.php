<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\BlogReport;
use App\Models\User;
use App\Notifications\BlogReportUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BlogModeration
{
    public static function blocked(BlogReport $report): bool
    {
        $target = $report->target();

        return $target instanceof BlogPost ? (bool) $target->publication_blocked : (bool) $target?->blog_suspended;
    }

    public function review(User $admin, BlogReport $report, string $status, string $decision): void
    {
        abort_unless($admin->is_admin, 403);
        abort_unless(in_array($status, ['upheld', 'dismissed'], true), 422);
        $decision = trim($decision);
        if ($decision === '' || mb_strlen($decision) > 4000) {
            throw ValidationException::withMessages(['decision' => __('reports.decision_required')]);
        }

        DB::transaction(function () use ($report, $status, $decision) {
            if (BlogReport::whereKey($report->id)->where('status', 'pending')->update(['status' => $status, 'decision' => $decision])) {
                $report->refresh();
                foreach ([$report->author, $report->reporter] as $recipient) {
                    $recipient?->notify((new BlogReportUpdate($report, $status))->locale(app()->getLocale()));
                }
            }
        });
    }

    public function setBlocked(User $admin, BlogReport $report, bool $blocked): void
    {
        abort_unless($admin->is_admin, 403);
        $target = $report->target();
        abort_unless($target, 404);
        $attribute = $target instanceof BlogPost ? 'publication_blocked' : 'blog_suspended';

        DB::transaction(function () use ($report, $target, $attribute, $blocked) {
            if ($target->newQuery()->whereKey($target->id)->where($attribute, !$blocked)->update([$attribute => $blocked])) {
                $event = $blocked ? 'blocked' : 'restored';
                $report->author->notify((new BlogReportUpdate($report, $event))->locale(app()->getLocale()));
            }
        });
        $report->unsetRelations();
    }
}
