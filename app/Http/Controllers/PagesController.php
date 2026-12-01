<?php

namespace App\Http\Controllers;

use App\Contracts\Services\WebPageServiceInterface;
use App\Models\Pattern;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PagesController extends Controller
{
    public function __construct(private WebPageServiceInterface $pageService) {}

    /**
     * Displays the specified page based on the provided slug.
     *
     * @param mixed $slug The slug of the page to display. If false, the default page is displayed.
     * @return InertiaResponse|HttpResponse The Inertia response containing the page data or an HTTP response.
     */
    public function view(mixed $slug = false): InertiaResponse|HttpResponse
    {
        return $this->renderPage($this->pageService->getPage($slug, auth()->id()));
    }

    /**
     * Displays the editor draft page for the specified pattern.
     *
     * @param Pattern $pattern The pattern instance for which to display the editor draft page.
     * @return InertiaResponse|HttpResponse The Inertia response containing the editor draft page data or an HTTP response.
     */
    public function editDraft(Pattern $pattern): InertiaResponse|HttpResponse
    {
        return $this->renderPage($this->pageService->getPage('editor', auth()->id(), $pattern));
    }

    /**
     * Renders the specified page with the given data.
     *
     * @param array{props: array, private: bool} $page The page data to render.
     * @return InertiaResponse|HttpResponse The Inertia response containing the rendered page data or an HTTP response.
     */
    private function renderPage(array $page): InertiaResponse|HttpResponse
    {
        $response = Inertia::render('Page', $page['props']);

        if ($page['private']) {
            return $response->toResponse(request())->header('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
