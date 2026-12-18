<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Http\Resources\SalesReportResource;
use App\Jobs\GenerateSalesReport;
use App\Models\Event;
use App\Models\SalesReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportController extends Controller
{
    /**
     * The most recently requested reports.
     */
    #[Authorize('viewAny', SalesReport::class)]
    public function index(): AnonymousResourceCollection
    {
        $reports = SalesReport::query()
            ->with('event:id,title')
            ->latest('id')
            ->paginate(20);

        return SalesReportResource::collection($reports);
    }

    /**
     * Queue a CSV sales report for the event; poll `show` until it is ready.
     */
    #[Authorize('create', SalesReport::class)]
    public function store(Request $request, Event $event): JsonResponse
    {
        $report = SalesReport::create([
            'event_id' => $event->id,
            'requested_by' => $request->user()->id,
            'status' => ReportStatus::Pending,
        ]);

        GenerateSalesReport::dispatch($report);

        return (new SalesReportResource($report->setRelation('event', $event)))
            ->response()
            ->setStatusCode(202);
    }

    #[Authorize('view', 'salesReport')]
    public function show(SalesReport $salesReport): SalesReportResource
    {
        return new SalesReportResource($salesReport->load('event:id,title'));
    }

    #[Authorize('view', 'salesReport')]
    public function download(SalesReport $salesReport): StreamedResponse
    {
        abort_unless($salesReport->isReady(), 409, 'The report is not ready yet.');

        $filename = sprintf('sales-%s-%s.csv', Str::slug($salesReport->event->title), $salesReport->completed_at->format('Y-m-d-His'));

        return Storage::disk(SalesReport::DISK)->download($salesReport->path, $filename, ['Content-Type' => 'text/csv']);
    }
}
