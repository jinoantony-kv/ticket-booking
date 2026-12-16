<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Events\BookingConfirmed;
use App\Http\Middleware\VerifyPaymentWebhookSignature;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * Send a webhook the way the payment provider would, signed unless told otherwise.
 *
 * @param  array<string, string>  $headerOverrides
 */
function sendWebhook(Payment $payment, string $type = 'payment.succeeded', array $headerOverrides = [], ?string $amount = null): TestResponse
{
    $body = json_encode([
        'id' => 'evt_test',
        'type' => $type,
        'data' => ['reference' => $payment->provider_reference, 'amount' => $amount ?? $payment->amount],
    ]);
    $timestamp = now()->getTimestamp();

    $headers = [
        VerifyPaymentWebhookSignature::TIMESTAMP_HEADER => (string) $timestamp,
        VerifyPaymentWebhookSignature::SIGNATURE_HEADER => VerifyPaymentWebhookSignature::sign($body, $timestamp),
        ...$headerOverrides,
    ];

    return postRawWebhook($body, $headers);
}

/**
 * POST the exact body bytes, since the signature covers the raw body.
 *
 * @param  array<string, string>  $headers
 */
function postRawWebhook(string $body, array $headers): TestResponse
{
    $server = collect($headers)
        ->mapWithKeys(fn ($value, $name) => ['HTTP_'.strtoupper(str_replace('-', '_', $name)) => $value])
        ->all();

    return test()->call('POST', '/api/webhooks/payments', server: [
        ...$server,
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], content: $body);
}

/**
 * A pending payment for a hold whose seats were really taken from a 10-seat event.
 */
function paymentForHold(array $bookingAttributes = [], int $quantity = 2): Payment
{
    $event = Event::factory()->published()->create(['capacity' => 10]);
    $event->reserveSeats($quantity);
    $booking = Booking::factory()->for($event)->create(['quantity' => $quantity, ...$bookingAttributes]);

    return Payment::factory()->for($booking)->create();
}

test('webhooks without a valid signature are rejected', function (array $headers) {
    $payment = paymentForHold();

    sendWebhook($payment, headerOverrides: $headers)->assertUnauthorized();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);
})->with([
    'wrong signature' => [[VerifyPaymentWebhookSignature::SIGNATURE_HEADER => str_repeat('a', 64)]],
    'missing signature' => [[VerifyPaymentWebhookSignature::SIGNATURE_HEADER => '']],
]);

test('replayed webhooks older than five minutes are rejected', function () {
    $payment = paymentForHold();
    $this->travel(-6)->minutes();
    $body = json_encode(['id' => 'evt_old', 'type' => 'payment.succeeded', 'data' => ['reference' => $payment->provider_reference, 'amount' => $payment->amount]]);
    $timestamp = now()->getTimestamp();
    $signature = VerifyPaymentWebhookSignature::sign($body, $timestamp);
    $this->travelBack();

    postRawWebhook($body, [
        VerifyPaymentWebhookSignature::TIMESTAMP_HEADER => (string) $timestamp,
        VerifyPaymentWebhookSignature::SIGNATURE_HEADER => $signature,
    ])->assertUnauthorized();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);
});

test('successful payment confirms the booking and emails the user', function () {
    Mail::fake();
    $payment = paymentForHold();
    $booking = $payment->booking;

    sendWebhook($payment)->assertNoContent();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->confirmed_at)->not->toBeNull()
        ->and($booking->event->available_seats)->toBe(8);
    Mail::assertSent(BookingConfirmedMail::class, fn ($mail) => $mail->hasTo($booking->user->email)
        && $mail->booking->is($booking));
});

test('a redelivered webhook is acknowledged but not processed twice', function () {
    EventFacade::fake([BookingConfirmed::class]);
    $payment = paymentForHold();

    sendWebhook($payment)->assertNoContent();
    sendWebhook($payment)->assertNoContent();

    EventFacade::assertDispatchedTimes(BookingConfirmed::class, 1);
});

test('a failed payment ends the hold and returns the seats', function () {
    EventFacade::fake([BookingConfirmed::class]);
    $payment = paymentForHold();

    sendWebhook($payment, 'payment.failed')->assertNoContent();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($payment->booking->status)->toBe(BookingStatus::Failed)
        ->and($payment->booking->event->available_seats)->toBe(10);
    EventFacade::assertNotDispatched(BookingConfirmed::class);
});

test('a mismatched amount is rejected', function () {
    $payment = paymentForHold();

    sendWebhook($payment, amount: '0.01')->assertUnprocessable();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);
});

test('payment for a hold that ran out but was not released yet still confirms', function () {
    $payment = paymentForHold(['expires_at' => now()->subMinute()]);

    sendWebhook($payment)->assertNoContent();

    expect($payment->booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($payment->booking->event->refresh()->available_seats)->toBe(8);
});

test('late payment for a released hold re-takes the seats when they are still free', function () {
    $event = Event::factory()->published()->create(['capacity' => 10]);
    $booking = Booking::factory()->expired()->for($event)->create(['quantity' => 3]);
    $payment = Payment::factory()->for($booking)->create();

    sendWebhook($payment)->assertNoContent();

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($event->refresh()->available_seats)->toBe(7)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
});

test('late payment for a released hold is refunded when the seats are gone', function () {
    EventFacade::fake([BookingConfirmed::class]);
    $event = Event::factory()->published()->create(['capacity' => 3]);
    $booking = Booking::factory()->expired()->for($event)->create(['quantity' => 2]);
    $payment = Payment::factory()->for($booking)->create();
    $event->reserveSeats(2);

    sendWebhook($payment)->assertNoContent();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Expired)
        ->and($event->refresh()->available_seats)->toBe(1);
    EventFacade::assertNotDispatched(BookingConfirmed::class);
});

test('payment for a cancelled booking is refunded', function () {
    $booking = Booking::factory()->create(['status' => BookingStatus::Cancelled]);
    $payment = Payment::factory()->for($booking)->create();

    sendWebhook($payment)->assertNoContent();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Cancelled);
});

test('unknown payment references return not found', function () {
    $payment = Payment::factory()->make(['provider_reference' => 'pay_unknown', 'amount' => '10.00']);

    sendWebhook($payment)->assertNotFound();
});

test('full flow: hold, pay, provider webhook, confirmation email', function () {
    Mail::fake();
    $event = Event::factory()->published()->create(['capacity' => 5, 'price' => 20]);
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum');

    $bookingId = $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/events/{$event->id}/bookings", ['quantity' => 2])->json('data.id');
    $reference = $this->postJson("/api/bookings/{$bookingId}/pay")->json('data.reference');

    sendWebhook(Payment::where('provider_reference', $reference)->sole())->assertNoContent();

    $this->getJson("/api/bookings/{$bookingId}")->assertJsonPath('data.status', BookingStatus::Confirmed->value);
    expect($event->refresh()->available_seats)->toBe(3);
    Mail::assertSent(BookingConfirmedMail::class);
});
