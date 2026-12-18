<?php

namespace App\Models;

use App\Enums\WaitlistStatus;
use Database\Factories\WaitlistEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin IdeHelperWaitlistEntry
 */
#[Fillable(['user_id', 'event_id', 'status', 'notified_at'])]
class WaitlistEntry extends Model
{
    /** @use HasFactory<WaitlistEntryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => WaitlistStatus::class,
            'notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Select each entry's place in its event's waiting line as a `position` column.
     *
     * @param  Builder<WaitlistEntry>  $query
     */
    #[Scope]
    protected function withPosition(Builder $query): void
    {
        $query->addSelect([
            'position' => self::query()
                ->from('waitlist_entries as ahead')
                ->selectRaw('count(*)')
                ->whereColumn('ahead.event_id', 'waitlist_entries.event_id')
                ->where('ahead.status', WaitlistStatus::Waiting)
                ->whereColumn('ahead.id', '<=', 'waitlist_entries.id'),
        ]);
    }
}
