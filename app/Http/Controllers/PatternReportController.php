<?php

namespace App\Http\Controllers;

use App\Contracts\Services\PatternReportServiceInterface;
use App\Http\Requests\StorePatternReportRequest;
use App\Models\Pattern;
use App\Models\PatternReport;
use App\Services\PatternImageExporter;
use App\Services\PatternReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatternReportController extends Controller
{
    public function __construct(private PatternReportServiceInterface $service) {}

    /**
     * Stores a new pattern report for the specified pattern.
     *
     * @param StorePatternReportRequest $request The HTTP request instance containing user information and input data.
     * @param Pattern $discussionPattern The pattern instance associated with the report being submitted.
     * @return JsonResponse A JSON response indicating successful creation of the pattern report.
     */
    public function store(StorePatternReportRequest $request, Pattern $discussionPattern): JsonResponse
    {
        $this->service->submit($discussionPattern, $request->user(),
            $request->validated());
        return response()->json([], 201);
    }

    /**
     * Retrieves the preview image for a specific pattern report.
     *
     * @param Request $request The HTTP request instance containing user information.
     * @param PatternReport $report The pattern report instance for which to retrieve the preview image.
     * @param PatternImageExporter $exporter The service responsible for rendering pattern images.
     * @return StreamedResponse A streamed response containing the preview image of the pattern report.
     */
    public function preview(Request $request, PatternReport $report, PatternImageExporter $exporter): StreamedResponse
    {
        abort_unless($request->user()->is_admin, 403);
        abort_unless($report->drawing, 404);
        $image = $exporter->render($report->drawing, false, 'bottom_up', 'left_to_right');
        return response()->stream(fn () => imagepng($image), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }
}
