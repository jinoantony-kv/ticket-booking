<?php

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Booking
 */
class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'quantity' => $this->quantity,
            'unit_price' => $this->unit_price,
            'total_amount' => $this->total_amount,
            'status' => $this->status,
            'expires_at' => $this->expires_at,
            'confirmed_at' => $this->confirmed_at,
            'created_at' => $this->created_at,
            'event' => new EventResource($this->whenLoaded('event')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }
}
