<?php

namespace App\Models;

use App\Jobs\NotifyNextWaitlistedUser;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @mixin IdeHelperEvent
 */
#[Fillable(['title', 'venue', 'date', 'capacity', 'price', 'poster_image', 'is_published', 'created_by'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * The private disk posters are stored on; they are exposed only through signed URLs.
     */
    public const string POSTER_DISK = 'local';

    /**
     * Cache key holding the current version of the public listing cache.
     */
    public const string LISTING_CACHE_VERSION_KEY = 'events:listing-version';

    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->available_seats ??= $event->capacity;
        });

        static::saved(fn () => static::refreshListingCache());
        static::deleted(fn () => static::refreshListingCache());
    }

    /**
     * The version that public listing cache keys include.
     */
    public static function listingCacheVersion(): string
    {
        return Cache::get(self::LISTING_CACHE_VERSION_KEY, 'initial');
    }

    /**
     * Move the public listing to a new cache version once the change is committed, so no cached page
     * shows the old event. Entries of the old version expire on their own.
     */
    public static function refreshListingCache(): void
    {
        DB::afterCommit(fn () => Cache::forever(self::LISTING_CACHE_VERSION_KEY, (string) Str::ulid()));
    }

    public function casts(): array
    {
        return [
            'date' => 'datetime',
            'capacity' => 'integer',
            'available_seats' => 'integer',
            'price' => 'decimal:2',
            'is_published' => 'boolean',
        ];
    }

    /**
     * The organizer or admin who created the event.
     *
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<WaitlistEntry, $this>
     */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /**
     * Published events that have not started yet.
     *
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('is_published', true)->where('date', '>', now());
    }

    /**
     * Whether seats can currently be booked for this event.
     */
    public function isBookable(): bool
    {
        return $this->is_published && $this->date->isFuture();
    }

    /**
     * Atomically take seats from the pool; returns false when not enough seats are left.
     */
    public function reserveSeats(int $quantity): bool
    {
        $reserved = static::query()
            ->whereKey($this->getKey())
            ->where('available_seats', '>=', $quantity)
            ->decrement('available_seats', $quantity) === 1;

        if ($reserved) {
            $this->available_seats -= $quantity;
            $this->syncOriginalAttribute('available_seats');
        }

        return $reserved;
    }

    /**
     * Atomically return seats to the pool and, once committed, let the first waitlisted user know.
     */
    public function releaseSeats(int $quantity): void
    {
        static::query()->whereKey($this->getKey())->increment('available_seats', $quantity);

        $this->available_seats += $quantity;
        $this->syncOriginalAttribute('available_seats');

        NotifyNextWaitlistedUser::dispatch($this)->afterCommit();
    }

    /**
     * Change the capacity while keeping already held and sold seats. Call on a row locked for update.
     *
     * @throws ValidationException
     */
    public function changeCapacity(int $capacity): void
    {
        $takenSeats = $this->capacity - $this->available_seats;

        if ($capacity < $takenSeats) {
            throw ValidationException::withMessages([
                'capacity' => "Capacity cannot be lower than the {$takenSeats} seats already held or sold.",
            ]);
        }

        $this->capacity = $capacity;
        $this->available_seats = $capacity - $takenSeats;
    }
}
