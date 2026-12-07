<?php

namespace App\Providers;

use App\Contracts\Services\BlogContentServiceInterface;
use App\Contracts\Services\BlogPostServiceInterface;
use App\Contracts\Services\CommentReportServiceInterface;
use App\Contracts\Services\EditorDraftServiceInterface;
use App\Contracts\Services\PageSectionsServiceInterface;
use App\Contracts\Services\PageServiceInterface;
use App\Contracts\Services\PasswordServiceInterface;
use App\Contracts\Services\PatternCommentServiceInterface;
use App\Contracts\Services\PatternReportServiceInterface;
use App\Contracts\Services\PatternServiceInterface;
use App\Contracts\Services\ProfileServiceInterface;
use App\Contracts\Services\WebPageServiceInterface;
use App\Services\BlogContentService;
use App\Services\BlogPostService;
use App\Services\CommentReportService;
use App\Services\EditorDraftService;
use App\Services\PageSectionsService;
use App\Services\PageService;
use App\Services\PasswordService;
use App\Services\PatternCommentService;
use App\Services\PatternReportService;
use App\Services\PatternService;
use App\Services\ProfileService;
use App\Models\Pattern;
use App\Models\User;
use App\Services\WebPageService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PageServiceInterface::class, PageService::class);
        $this->app->bind(PageSectionsServiceInterface::class, PageSectionsService::class);
        $this->app->bind(ProfileServiceInterface::class, ProfileService::class);
        $this->app->bind(PasswordServiceInterface::class, PasswordService::class);
        $this->app->bind(PatternServiceInterface::class, PatternService::class);
        $this->app->bind(CommentReportServiceInterface::class, CommentReportService::class);
        $this->app->bind(PatternCommentServiceInterface::class, PatternCommentService::class);
        $this->app->bind(PatternReportServiceInterface::class, PatternReportService::class);
        $this->app->bind(WebPageServiceInterface::class, WebPageService::class);
        $this->app->bind(EditorDraftServiceInterface::class, EditorDraftService::class);
        $this->app->bind(BlogPostServiceInterface::class, BlogPostService::class);
        $this->app->bind(BlogContentServiceInterface::class, BlogContentService::class);

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::bind('discussionPattern', fn (string $value) =>
            Pattern::query()->publiclyShared()->forAudience(auth()->id())->findOrFail(decodeModelId($value))
        );
        Route::bind('author', fn (string $value) => User::findOrFail(decodeModelId($value)));
        Vite::prefetch(concurrency: 3);
    }
}
