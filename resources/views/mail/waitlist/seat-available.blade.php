<x-mail::message>
# Seats are available

Good news: seats for **{{ $event->title }}** just opened up.

{{ $event->venue }} · {{ $event->date->format('D, j M Y \a\t g:i A') }}

Seats go to whoever books first, so grab yours soon. You have been taken off the waitlist; join again if you miss out.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
