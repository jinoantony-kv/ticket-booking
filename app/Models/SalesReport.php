<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Database\Factories\SalesReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin IdeHelperSalesReport
 */
#[Fillable(['event_id', 'requested_by', 'status', 'path', 'row_count', 'completed_at'])]
class SalesReport extends Model
{
    /** @use HasFactory<SalesReportFactory> */
    use HasFactory;

    /**
     * The private disk generated reports are written to; only admins can download them.
     */
    public const string DISK = 'local';

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'row_count' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Whether the CSV has been generated and can be downloaded.
     */
    public function isReady(): bool
    {
        return $this->status === ReportStatus::Completed && $this->path !== null;
    }
}
