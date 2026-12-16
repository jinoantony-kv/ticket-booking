<x-mail::message>
# Booking confirmed

Hi {{ $booking->user->name }},

Your booking is confirmed. See you there!

<x-mail::table>
| | |
| :-- | :-- |
| **Event** | {{ $booking->event->title }} |
| **Venue** | {{ $booking->event->venue }} |
| **Date** | {{ $booking->event->date->format('D, j M Y \a\t g:i A') }} |
| **Tickets** | {{ $booking->quantity }} |
| **Total paid** | {{ $booking->total_amount }} |
| **Booking reference** | #{{ $booking->id }} |
</x-mail::table>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
