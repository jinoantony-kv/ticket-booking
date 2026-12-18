<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Events\BookingConfirmed;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @mixin IdeHelperBooking
 */
#[Fillable(['user_id', 'event_id', 'idempotency_key', 'quantity', 'unit_price', 'total_amount', 'status', 'expires_at', 'confirmed_at'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /**
     * How long seats are held before they are released.
     */
    public const int HOLD_MINUTES = 10;

    /**
     * The most seats a single booking may hold.
     */
    public const int MAX_SEATS = 10;

    /**
     * Confirmed bookings can be cancelled until this many hours before the event starts.
     */
    public const int CANCELLATION_CUTOFF_HOURS = 24;

    /**
     * Cache key of the admin sales stats; cleared whenever a booking changes.
     */
    public const string SALES_STATS_CACHE_KEY = 'stats:sales';

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetSalesStats());
        static::deleted(fn () => static::forgetSalesStats());
    }

    /**
     * Tickets sold and revenue across all confirmed bookings. Cancelled (refunded) bookings do not count.
     *
     * @return array{tickets_sold: int, revenue: string, confirmed_bookings: int, generated_at: string}
     */
    public static function salesStats(): array
    {
        return Cache::remember(self::SALES_STATS_CACHE_KEY, now()->addHour(), function () {
            $totals = static::query()
                ->where('status', BookingStatus::Confirmed)
                ->toBase()
                ->selectRaw('count(*) as bookings, coalesce(sum(quantity), 0) as tickets, coalesce(sum(total_amount), 0) as revenue')
                ->first();

            return [
                'tickets_sold' => (int) $totals->tickets,
                'revenue' => number_format((float) $totals->revenue, 2, '.', ''),
                'confirmed_bookings' => (int) $totals->bookings,
                'generated_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * Clear the sales stats once the current transaction commits, so a concurrent request cannot
     * cache the old numbers again in between.
     */
    public static function forgetSalesStats(): void
    {
        DB::afterCommit(fn () => Cache::forget(self::SALES_STATS_CACHE_KEY));
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'status' => BookingStatus::class,
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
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
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Whether the seats are still held and may be paid for.
     */
    public function isHoldActive(): bool
    {
        return $this->status === BookingStatus::Pending && $this->expires_at->isFuture();
    }

    /**
     * End a pending hold with the given status and return its seats to the event.
     * Returns false when the booking is no longer pending (another process got there first).
     */
    public function releaseHold(BookingStatus $status): bool
    {
        return DB::transaction(function () use ($status) {
            if (! $this->transitionFrom(BookingStatus::Pending, ['status' => $status])) {
                return false;
            }

            $this->event->releaseSeats($this->quantity);

            return true;
        });
    }

    /**
     * Whether a confirmed booking is still far enough from the event to be cancelled.
     */
    public function isWithinCancellationWindow(): bool
    {
        return $this->event->date->isAfter(now()->addHours(self::CANCELLATION_CUTOFF_HOURS));
    }

    /**
     * Cancel a confirmed booking: refund its payment (simulated) and return the seats to the event.
     * Returns false when the booking is no longer confirmed.
     */
    public function cancelConfirmed(): bool
    {
        return DB::transaction(function () {
            if (! $this->transitionFrom(BookingStatus::Confirmed, ['status' => BookingStatus::Cancelled])) {
                return false;
            }

            $this->payments()
                ->where('status', PaymentStatus::Succeeded)
                ->update(['status' => PaymentStatus::Refunded, 'updated_at' => now()]);

            $this->event->releaseSeats($this->quantity);

            return true;
        });
    }

    /**
     * Confirm the booking after a successful payment. A pending booking still owns its seats, even past
     * its expiry, because they have not been released yet. An expired booking tries to take its seats
     * back. Returns false when the seats can no longer be secured, meaning the payment must be refunded.
     */
    public function confirm(): bool
    {
        return DB::transaction(function () {
            $confirmed = match ($this->status) {
                BookingStatus::Pending => $this->transitionFrom(BookingStatus::Pending, $this->confirmedAttributes()),
                BookingStatus::Expired => $this->reclaimSeatsAndConfirm(),
                default => false,
            };

            if ($confirmed) {
                BookingConfirmed::dispatch($this);
            }

            return $confirmed;
        });
    }

    /**
     * Take the seats of an expired booking back, giving them up again if the booking changed meanwhile.
     */
    private function reclaimSeatsAndConfirm(): bool
    {
        if (! $this->event->reserveSeats($this->quantity)) {
            return false;
        }

        if (! $this->transitionFrom(BookingStatus::Expired, $this->confirmedAttributes())) {
            $this->event->releaseSeats($this->quantity);

            return false;
        }

        return true;
    }

    /**
     * @return array{status: BookingStatus, confirmed_at: Carbon}
     */
    private function confirmedAttributes(): array
    {
        return ['status' => BookingStatus::Confirmed, 'confirmed_at' => now()];
    }

    /**
     * Apply the attributes only if the row is still in the expected status, so racing processes
     * (webhook, expiry sweeper, user cancellation) can never both win.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function transitionFrom(BookingStatus $expected, array $attributes): bool
    {
        $updated = static::query()
            ->whereKey($this->getKey())
            ->where('status', $expected)
            ->update([...$attributes, 'updated_at' => now()]) === 1;

        if ($updated) {
            $this->forceFill($attributes)->syncOriginal();
            static::forgetSalesStats();
        }

        return $updated;
    }
}
