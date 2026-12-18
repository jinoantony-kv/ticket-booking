<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Models\Booking;
use App\Models\SalesReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Writes every sold booking of an event to a CSV, reading the bookings in chunks so memory stays flat
 * however many there are. Cancelled bookings are included (with their status) because they were sales.
 */
class GenerateSalesReport implements ShouldQueue
{
    use Queueable;

    /**
     * How many bookings are loaded into memory at a time.
     */
    public const int CHUNK_SIZE = 500;

    public const array HEADER = [
        'booking_id', 'confirmed_at', 'customer_name', 'customer_email',
        'quantity', 'unit_price', 'total_amount', 'status',
    ];

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public SalesReport $report) {}

    public function handle(): void
    {
        $this->report->update(['status' => ReportStatus::Processing]);

        $csv = fopen('php://temp', 'w+');
        $this->writeRow($csv, self::HEADER);
        $rowCount = 0;

        Booking::query()
            ->whereBelongsTo($this->report->event)
            ->whereNotNull('confirmed_at')
            ->with('user:id,name,email')
            ->chunkById(self::CHUNK_SIZE, function (Collection $bookings) use ($csv, &$rowCount) {
                foreach ($bookings as $booking) {
                    $this->writeRow($csv, [
                        $booking->id,
                        $booking->confirmed_at->toIso8601String(),
                        $booking->user->name,
                        $booking->user->email,
                        $booking->quantity,
                        $booking->unit_price,
                        $booking->total_amount,
                        $booking->status->value,
                    ]);
                    $rowCount++;
                }
            });

        $path = "reports/sales-event-{$this->report->event_id}-{$this->report->id}.csv";

        rewind($csv);
        Storage::disk(SalesReport::DISK)->writeStream($path, $csv);
        fclose($csv);

        $this->report->update([
            'status' => ReportStatus::Completed,
            'path' => $path,
            'row_count' => $rowCount,
            'completed_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->report->update(['status' => ReportStatus::Failed]);
    }

    /**
     * Write one CSV row. Cells that a spreadsheet would run as a formula (customer names are user input)
     * are prefixed with a quote so they are shown as text.
     *
     * @param  resource  $csv
     * @param  array<int, mixed>  $cells
     */
    private function writeRow($csv, array $cells): void
    {
        $cells = array_map(
            fn (mixed $cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell,
            $cells,
        );

        fputcsv($csv, $cells, escape: '');
    }
}
