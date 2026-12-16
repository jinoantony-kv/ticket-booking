<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:release-expired')]
#[Description('Expire seat holds that ran out and return their seats to the event')]
class ReleaseExpiredBookings extends Command
{
    public function handle(): int
    {
        $released = 0;

        Booking::query()
            ->with('event')
            ->where('status', BookingStatus::Pending)
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($bookings) use (&$released) {
                foreach ($bookings as $booking) {
                    // False when a webhook or the user changed the booking in the meantime.
                    if ($booking->releaseHold(BookingStatus::Expired)) {
                        $released++;
                    }
                }
            });

        $this->info("Released {$released} expired booking(s).");

        return self::SUCCESS;
    }
}
