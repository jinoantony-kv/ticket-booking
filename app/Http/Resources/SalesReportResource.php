<?php

namespace App\Http\Resources;

use App\Models\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalesReport
 */
class SalesReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'status' => $this->status,
            'row_count' => $this->row_count,
            'download_url' => $this->isReady() ? route('sales-reports.download', $this->resource) : null,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'event' => $this->whenLoaded('event', fn () => [
                'id' => $this->event->id,
                'title' => $this->event->title,
            ]),
        ];
    }
}
