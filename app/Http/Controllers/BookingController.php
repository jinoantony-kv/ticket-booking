<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\PaymentResource;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    /**
     * Hold seats for the current user for Booking::HOLD_MINUTES.
     */
    public function store(StoreBookingRequest $request, Event $event): BookingResource
    {
        abort_unless($event->isBookable(), 422, 'This event is not open for booking.');

        $user = $request->user();
        $quantity = $request->integer('quantity');

        // Free this user's own holds that ran out but the expiry sweeper has not reached yet.
        $user->bookings()
            ->where('status', BookingStatus::Pending)
            ->where('expires_at', '<=', now())
            ->get()
            ->each(fn (Booking $booking) => $booking->releaseHold(BookingStatus::Expired));

        try {
            $booking = DB::transaction(function () use ($user, $event, $quantity) {
                // The partial unique index rejects a second active hold for the same user.
                $booking = $user->bookings()->create([
                    'event_id' => $event->id,
                    'quantity' => $quantity,
                    'unit_price' => $event->price,
                    'total_amount' => round((float) $event->price * $quantity, 2),
                    'status' => BookingStatus::Pending,
                    'expires_at' => now()->addMinutes(Booking::HOLD_MINUTES),
                ]);

                abort_unless($event->reserveSeats($quantity), 409, 'Not enough seats available.');

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'You already have seats on hold. Pay for or cancel that booking first.');
        }

        return new BookingResource($booking);
    }

    #[Authorize('view', 'booking')]
    public function show(Booking $booking): BookingResource
    {
        return new BookingResource($booking);
    }

    /**
     * Start a (simulated) payment for an active hold. Paying does not extend the hold.
     */
    #[Authorize('pay', 'booking')]
    public function pay(Booking $booking): PaymentResource
    {
        $payment = DB::transaction(function () use ($booking) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            abort_unless($booking->isHoldActive(), 409, 'This booking can no longer be paid for.');

            return $booking->payments()->where('status', PaymentStatus::Pending)->first()
                ?? $booking->payments()->create([
                    'provider_reference' => Payment::newProviderReference(),
                    'amount' => $booking->total_amount,
                    'status' => PaymentStatus::Pending,
                ]);
        });

        return new PaymentResource($payment);
    }

    /**
     * Give up a hold early so its seats return to the event straight away.
     */
    #[Authorize('delete', 'booking')]
    public function destroy(Booking $booking): Response
    {
        abort_unless(
            $booking->releaseHold(BookingStatus::Cancelled),
            409,
            'Only bookings that are still on hold can be cancelled.',
        );

        return response()->noContent();
    }
}
