<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Models\Event;
use Illuminate\Routing\Attributes\Controllers\Authorize;

class EventController extends Controller
{
    #[Authorize('create-events', Event::class)]
    public function store(StoreEventRequest $request)
    {
        $data = $request->validated();
        $event = Event::create([...$data, 'created_by' => $request->user()->id]);
        return response()->json($event, 201);
    }

    #[Authorize('manage-events', 'event')]
    public function update(UpdateEventRequest $request, Event $event)
    {
        $data = $request->validated();
        $event->update($data);
        return response()->json($event);
    }
}
