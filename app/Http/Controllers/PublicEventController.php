<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListUpcomingEventsRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PublicEventController extends Controller
{
    /**
     * How long a page of results is cached. Seat counts may lag by up to this long; booking itself
     * always checks the live count.
     */
    public const int CACHE_SECONDS = 30;

    /**
     * Upcoming published events, filtered and paginated. No sign-in needed.
     */
    public function index(ListUpcomingEventsRequest $request): JsonResponse
    {
        $filters = $request->validated();

        // Cache the rendered array, not the paginator: the cache only unserializes plain values.
        $payload = Cache::remember(
            $this->cacheKey($filters),
            now()->addSeconds(self::CACHE_SECONDS),
            fn () => EventResource::collection($this->search($filters))->response($request)->getData(true),
        );

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Event>
     */
    private function search(array $filters): LengthAwarePaginator
    {
        return Event::query()
            ->upcoming()
            ->with('organizer:id,name')
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->whereLike('title', "%{$search}%"))
            ->when($filters['venue'] ?? null, fn (Builder $query, string $venue) => $query->whereLike('venue', "%{$venue}%"))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('date', '<=', $to))
            ->when(isset($filters['min_price']), fn (Builder $query) => $query->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $query) => $query->where('price', '<=', $filters['max_price']))
            ->when($filters['has_seats'] ?? false, fn (Builder $query) => $query->where('available_seats', '>', 0))
            ->orderBy('date')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? ListUpcomingEventsRequest::DEFAULT_PER_PAGE)
            ->withQueryString();
    }

    /**
     * One cache entry per filter combination and page. The version changes whenever an event is saved,
     * so edits show up at once instead of after the cache expires.
     *
     * @param  array<string, mixed>  $filters
     */
    private function cacheKey(array $filters): string
    {
        ksort($filters);

        return sprintf('events:upcoming:%s:%s', Event::listingCacheVersion(), md5(json_encode($filters)));
    }
}
