<?php

namespace App\Jobs;

use App\Enums\WaitlistStatus;
use App\Mail\WaitlistSeatAvailableMail;
use App\Models\Event;
use App\Models\WaitlistEntry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the first person waiting for an event that seats are available again. Notify-only: the seats
 * are back in the public pool, so whoever books first gets them.
 */
class NotifyNextWaitlistedUser implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Event $event) {}

    public function handle(): void
    {
        $event = $this->event->refresh();

        if ($event->available_seats === 0 || ! $event->isBookable()) {
            return;
        }

        $entry = $event->waitlistEntries()
            ->where('status', WaitlistStatus::Waiting)
            ->oldest('id')
            ->first();

        if (! $entry) {
            return;
        }

        // Conditional update so two jobs racing for the same entry only email once.
        $claimed = WaitlistEntry::query()
            ->whereKey($entry->id)
            ->where('status', WaitlistStatus::Waiting)
            ->update(['status' => WaitlistStatus::Notified, 'notified_at' => now(), 'updated_at' => now()]) === 1;

        if ($claimed) {
            Mail::to($entry->user)->send(new WaitlistSeatAvailableMail($event));
        }
    }
}
