<?php

namespace App\Listeners;

use App\Events\BookingConfirmed;
use App\Mail\BookingConfirmedMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

class SendBookingConfirmationEmail implements ShouldQueue
{
    /**
     * The number of times the queued listener may be attempted.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before retrying after a failure.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 60];

    public function handle(BookingConfirmed $event): void
    {
        $booking = $event->booking->loadMissing(['user', 'event']);

        Mail::to($booking->user)->send(new BookingConfirmedMail($booking));
    }
}
