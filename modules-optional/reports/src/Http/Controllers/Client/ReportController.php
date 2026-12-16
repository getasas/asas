<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Reports\Http\Requests\StoreReportRequest;
use Modules\Reports\Http\Resources\ReportResource;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Support\Reasons;
use Modules\Reports\Support\ReportTargets;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /** The reasons to pick from and the types that can be reported. */
    public function reasons(): JsonResponse
    {
        return json(['reasons' => Reasons::all(), 'types' => ReportTargets::aliases(), 'note_max' => (int) config('reports.note_max', 1000)]);
    }

    /** A report again of the same open item answers the report already made (200), a new one is 201. */
    public function store(StoreReportRequest $request): JsonResponse
    {
        [$report, $created] = $this->reports->report(
            $request->user(), $request->validated('type'), (int) $request->validated('id'), $request->validated('reason'), $request->validated('note'),
        );

        return json(
            new ReportResource($report),
            $created ? __('Thank you. Your report was sent.') : __('You already reported this. We are looking at it.'),
            headerStatus: $created ? 201 : 200,
        );
    }
}
