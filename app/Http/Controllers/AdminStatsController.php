<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;

class AdminStatsController extends Controller
{
    /**
     * Tickets sold and revenue across all events, served from the cache until a booking changes.
     */
    #[Authorize('viewStats', Booking::class)]
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => Booking::salesStats()]);
    }
}
