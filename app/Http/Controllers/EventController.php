<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EventController extends Controller
{
    #[Authorize('create', Event::class)]
    public function store(StoreEventRequest $request): EventResource
    {
        $data = $request->validated();
        $data['poster_image'] = $request->file('poster_image')?->store('posters', Event::POSTER_DISK);
        $data['created_by'] = $request->user()->id;

        return new EventResource(Event::create($data));
    }

    #[Authorize('update', 'event')]
    public function update(UpdateEventRequest $request, Event $event): EventResource
    {
        $data = $request->validated();
        unset($data['poster_image']);

        [$event, $previousPoster] = DB::transaction(function () use ($request, $event, $data) {
            // Lock the row so a capacity change cannot race with seats being held or released.
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $previousPoster = $event->poster_image;

            if (array_key_exists('capacity', $data)) {
                $event->changeCapacity($data['capacity']);
                unset($data['capacity']);
            }

            if ($request->hasFile('poster_image')) {
                $data['poster_image'] = $request->file('poster_image')->store('posters', Event::POSTER_DISK);
            }

            $event->fill($data)->save();

            return [$event, $previousPoster];
        });

        if ($previousPoster && $previousPoster !== $event->poster_image) {
            Storage::disk(Event::POSTER_DISK)->delete($previousPoster);
        }

        return new EventResource($event);
    }

    #[Authorize('publish', 'event')]
    public function publish(Event $event): EventResource
    {
        $event->update(['is_published' => true]);

        return new EventResource($event);
    }

    public function get(Request $request): ResourceCollection
    {
        $events = $request->user()->role === UserRole::Organizer
            ? Event::where('created_by', $request->user()->id)->get()
            : Event::all();

        return EventResource::collection($events);
    }
}
