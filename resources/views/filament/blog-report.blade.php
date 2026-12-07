<div class="space-y-4">
    <p><strong>{{ __('blog.title') }}</strong> {{ $report->subject }}</p>
    <div>
        <strong>{{ __('reports.message') }}</strong>
        <p class="whitespace-pre-wrap break-words">{{ $report->message }}</p>
    </div>
    @if ($report->article_text !== null)
        <div>
            <strong>{{ __('blog.body') }}</strong>
            <p class="whitespace-pre-wrap break-words max-h-96 overflow-auto">{{ $report->article_text }}</p>
        </div>
    @endif
    @if ($report->decision !== null)
        <div>
            <strong>{{ __('reports.decision') }}</strong>
            <p class="whitespace-pre-wrap break-words">{{ $report->decision }}</p>
        </div>
    @endif
    @if ($report->target())
        <a class="underline" href="{{ $report->scope === 'article' ? route('blog.show', $report->post) : route('blog.author', encodeModelId($report->author_id)) }}">
            {{ $report->scope === 'article' ? __('blog.report_scope_article') : __('blog.report_scope_blog') }}
        </a>
    @endif
</div>
