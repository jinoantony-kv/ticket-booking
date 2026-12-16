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
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    /**
     * The current user's bookings, newest first, with their event and payments.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bookings = $request->user()->bookings()
            ->with(['event', 'payments' => fn ($query) => $query->orderBy('id')])
            ->latest('id')
            ->paginate(20);

        return BookingResource::collection($bookings);
    }

    /**
     * Hold seats for the current user for Booking::HOLD_MINUTES. The Idempotency-Key header makes
     * retries safe: repeating a request with the same key returns the booking it already created.
     */
    public function store(StoreBookingRequest $request, Event $event): BookingResource
    {
        $idempotencyKey = $request->header('Idempotency-Key');

        abort_if(
            ! is_string($idempotencyKey) || $idempotencyKey === '' || strlen($idempotencyKey) > 255,
            400,
            'The Idempotency-Key header is required (max 255 characters).',
        );

        $user = $request->user();
        $quantity = $request->integer('quantity');

        if ($existing = $user->bookings()->where('idempotency_key', $idempotencyKey)->first()) {
            return $this->replay($existing, $event, $quantity);
        }

        abort_unless($event->isBookable(), 422, 'This event is not open for booking.');

        // Free this user's own holds that ran out but the expiry sweeper has not reached yet.
        $user->bookings()
            ->where('status', BookingStatus::Pending)
            ->where('expires_at', '<=', now())
            ->get()
            ->each(fn (Booking $booking) => $booking->releaseHold(BookingStatus::Expired));

        try {
            $booking = DB::transaction(function () use ($user, $event, $quantity, $idempotencyKey) {
                // Unique indexes reject a second active hold and a reused idempotency key.
                $booking = $user->bookings()->create([
                    'event_id' => $event->id,
                    'idempotency_key' => $idempotencyKey,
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
            // A concurrent request with the same key won the race: answer with its booking.
            if ($existing = $user->bookings()->where('idempotency_key', $idempotencyKey)->first()) {
                return $this->replay($existing, $event, $quantity);
            }

            abort(409, 'You already have seats on hold. Pay for or cancel that booking first.');
        }

        return new BookingResource($booking);
    }

    #[Authorize('view', 'booking')]
    public function show(Booking $booking): BookingResource
    {
        return new BookingResource($booking->load(['event', 'payments' => fn ($query) => $query->orderBy('id')]));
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
     * Cancel a booking. A hold is simply released; a confirmed booking can be cancelled until
     * Booking::CANCELLATION_CUTOFF_HOURS before the event and is refunded (simulated).
     */
    #[Authorize('delete', 'booking')]
    public function destroy(Booking $booking): Response
    {
        if ($booking->status === BookingStatus::Confirmed) {
            abort_unless(
                $booking->isWithinCancellationWindow(),
                409,
                'Bookings can only be cancelled up to '.Booking::CANCELLATION_CUTOFF_HOURS.' hours before the event.',
            );
        }

        $cancelled = match ($booking->status) {
            BookingStatus::Pending => $booking->releaseHold(BookingStatus::Cancelled),
            BookingStatus::Confirmed => $booking->cancelConfirmed(),
            default => false,
        };

        abort_unless($cancelled, 409, 'This booking can no longer be cancelled.');

        return response()->noContent();
    }

    /**
     * Answer a repeated request with the booking its idempotency key already created.
     */
    private function replay(Booking $booking, Event $event, int $quantity): BookingResource
    {
        abort_unless(
            $booking->event_id === $event->id && $booking->quantity === $quantity,
            422,
            'This Idempotency-Key was already used for a different booking request.',
        );

        return new BookingResource($booking);
    }
}
