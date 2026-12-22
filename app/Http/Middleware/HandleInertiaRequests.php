<?php

namespace App\Http\Middleware;

use App\Models\Language;
use App\Models\Layout;
use App\Models\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $locale = LocaleMiddleware::getLocale();
        $currentLang = Schema::hasTable('languages') ? array_filter(Language::getDropdownList(), function ($item) {
            return $item['current'] === true;
        }) : [];
        $navMenu = Schema::hasTable('languages') ? Page::getNavbarMenu() : [];
        $user = !is_null(auth()->user()) ? auth()->user() : null;
        $layouts = Schema::hasTable('layouts') ? Layout::all() : new Collection;
        [$socials, $layouts] = $layouts->partition(fn (Layout $layout) => isset(Layout::FOOTER_SOCIALS[$layout->slug]));
        $socialLinks = $socials->filter(fn (Layout $layout) => Str::isUrl($layout->link, ['http', 'https']))
            ->mapWithKeys(fn (Layout $layout) => [Layout::FOOTER_SOCIALS[$layout->slug] => $layout->link]);
        $layoutProps = $layouts->load('translate')->mapWithKeys(function (Layout $item) {
            $data = ['title' => $item->translate->title];
            if ($item->link !== null) {
                $data['link'] = $item->link;
            }
            return [$item->slug => $data];
        });

        $result = array_merge(parent::share($request), [
            'flash' => [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
            ],
            'langs' => Language::getDropdownList(),
            'user' => $user,
            'url' => is_null($locale) ? $request->getPathInfo() : str_replace("/$locale", "", $request->getPathInfo()),
            'locale' => $locale ?? '',
            'bead_preview_label' => fn () => __('main.bead_preview'),
            'editor_image_underlay' => fn () => __('main.editor_image_underlay'),
            'publicationEditLabel' => fn () => __('main.gallery_publication.edit'),
            'patternLikeLabels' => fn () => __('main.pattern_likes'),
            'patternDownloadLabels' => fn () => __('main.pattern_download'),
            'galleryCardLabels' => fn () => [
                'reportLabels' => [...__('reports'), ...__('pattern_reports')],
                ...\Illuminate\Support\Arr::only(__('main.own_gallery'), ['photo', 'preview', 'empty', 'likes']),
                'search' => __('main.author_gallery.search'),
            ],
            'privateCopyEditLabel' => fn () => __('main.private_copy_editor.edit'),
            'passwordResetModal' => fn () => [
                'url' => route('password.email', absolute: false),
                'labels' => __('passwords.modal'),
                'sent' => __('passwords.sent'),
            ],
            'loginModal' => fn () => [
                'url' => route('login', absolute: false),
                'status' => $request->session()->get('status'),
            ],
            'newPasswordModal' => fn () => $request->query('modal') === 'reset-password'
                && $request->session()->has('password_reset') ? [
                    'email' => $request->session()->get('password_reset.email'),
                    'resetId' => $request->session()->get('password_reset.id'),
                    'url' => route('password.store', absolute: false),
                    'labels' => __('passwords.modal'),
                ] : null,
            'bead_preview_offsets' => fn () => __('main.bead_preview_offsets'),
            'bead_dictation' => fn () => __('main.bead_dictation'),
            'editor_draft_archive_error' => fn () => __('main.editor_draft_archive_error'),
            'current_lang' => !empty($currentLang) ? array_values($currentLang)[0] : [],
            'nav_menu' => fn () => [...$navMenu, ['id' => 'blog', 'href' => '/blog', 'title' => __('blog.index')]],
            'blogLabels' => fn () => __('blog'),
            'popularPatternLabels' => fn () => __('main.popular_patterns'),
            'footerSocialLinks' => $socialLinks->all(),
            'routes' => [
                'logoLink' => !is_null($user) && $user?->is_admin ? route('filament.adminpannel.pages.dashboard') : '/',
                'myGallery' => $user ? route('gallery.mine', absolute: false) : null,
                'myBlog' => $user ? route('blog.author', encodeModelId($user->id), absolute: false) : null,
            ],
        ], $layoutProps->all());

        return $result;
    }
}
