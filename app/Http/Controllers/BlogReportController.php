<?php

namespace App\Http\Controllers;

use App\Contracts\Services\BlogContentServiceInterface;
use App\Models\BlogPost;
use App\Models\BlogReport;
use App\Models\User;
use App\Notifications\BlogReportUpdate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BlogReportController extends Controller
{
    public function article(Request $request, BlogPost $post, BlogContentServiceInterface $content): Response
    {
        abort_unless($post->isVisibleTo($request->user()->id), 404);
        $text = html_entity_decode(strip_tags($content->render($post)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $this->store($request, $post->user, $post, $text);
    }

    public function author(Request $request, User $author): Response
    {
        abort_if($author->blog_suspended, 404);

        return $this->store($request, $author);
    }

    private function store(Request $request, User $author, ?BlogPost $post = null, ?string $text = null): Response
    {
        $viewer = $request->user()->id;
        abort_if($viewer === (int) $author->id, 403);
        $data = $request->validate([
            'topic' => ['required', Rule::in(array_keys(__('reports.topics')))],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        DB::transaction(function () use ($viewer, $author, $post, $text, $data) {
            User::query()->lockForUpdate()->findOrFail($viewer);
            $scope = $post ? 'article' : 'blog';
            $duplicate = BlogReport::where('reporter_id', $viewer)->where('author_id', $author->id)
                ->where('scope', $scope)->where('blog_post_id', $post?->id)->where('status', 'pending')->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['topic' => __('blog.report_pending')]);
            }

            $report = BlogReport::create([
                ...$data,
                'reporter_id' => $viewer,
                'author_id' => $author->id,
                'blog_post_id' => $post?->id,
                'scope' => $scope,
                'subject' => $post?->title ?? $author->login,
                'article_text' => $text,
            ]);
            $author->notify((new BlogReportUpdate($report, 'received'))->locale(app()->getLocale()));
        });

        return response()->noContent();
    }
}
