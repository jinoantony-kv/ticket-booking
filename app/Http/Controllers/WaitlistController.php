<?php

namespace App\Http\Controllers;

use App\Enums\WaitlistStatus;
use App\Http\Resources\WaitlistEntryResource;
use App\Models\Event;
use App\Models\WaitlistEntry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class WaitlistController extends Controller
{
    /**
     * The waitlists the current user is still waiting on.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $entries = WaitlistEntry::query()
            ->with('event')
            ->withPosition()
            ->whereBelongsTo($request->user())
            ->where('status', WaitlistStatus::Waiting)
            ->oldest('id')
            ->get();

        return WaitlistEntryResource::collection($entries);
    }

    /**
     * Join the waitlist of a sold-out event.
     */
    public function store(Request $request, Event $event): WaitlistEntryResource
    {
        abort_unless($event->isBookable(), 422, 'This event is not open for booking.');
        abort_if($event->available_seats > 0, 409, 'Seats are available; book them directly.');

        try {
            $entry = $event->waitlistEntries()->create([
                'user_id' => $request->user()->id,
                'status' => WaitlistStatus::Waiting,
            ]);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'You are already on the waitlist for this event.');
        }

        $entry->position = WaitlistEntry::query()->withPosition()->whereKey($entry->id)->value('position');

        return new WaitlistEntryResource($entry->load('event'));
    }

    /**
     * Leave a waitlist.
     */
    public function destroy(Request $request, WaitlistEntry $waitlistEntry): Response
    {
        abort_unless($waitlistEntry->user_id === $request->user()->id, 403);

        $waitlistEntry->delete();

        return response()->noContent();
    }
}
