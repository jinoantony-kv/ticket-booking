<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * How long a signed poster URL stays valid.
     */
    private const int POSTER_URL_TTL_MINUTES = 60;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'venue' => $this->venue,
            'date' => $this->date,
            'capacity' => $this->capacity,
            'available_seats' => $this->available_seats,
            'price' => $this->price,
            'is_published' => $this->is_published,
            'poster_url' => $this->poster_image
                ? Storage::disk(Event::POSTER_DISK)->temporaryUrl(
                    $this->poster_image,
                    now()->addMinutes(self::POSTER_URL_TTL_MINUTES),
                )
                : null,
            'created_by' => $this->created_by,
            'organizer' => $this->whenLoaded('organizer', fn () => [
                'id' => $this->organizer->id,
                'name' => $this->organizer->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
