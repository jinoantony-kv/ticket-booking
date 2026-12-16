<?php

use App\Http\Middleware\VerifyPaymentWebhookSignature;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('it sends a correctly signed webhook for the payment', function (array $options, string $type) {
    Http::fake();
    $payment = Payment::factory()->create();

    $this->artisan('payments:simulate', ['reference' => $payment->provider_reference, ...$options])
        ->assertSuccessful();

    Http::assertSent(function (Request $request) use ($payment, $type) {
        $timestamp = (int) $request->header(VerifyPaymentWebhookSignature::TIMESTAMP_HEADER)[0];

        return $request->url() === route('webhooks.payments')
            && $request['type'] === $type
            && $request['data']['reference'] === $payment->provider_reference
            && $request->header(VerifyPaymentWebhookSignature::SIGNATURE_HEADER)[0]
                === VerifyPaymentWebhookSignature::sign($request->body(), $timestamp);
    });
})->with([
    'success' => [[], 'payment.succeeded'],
    'failure' => [['--fail' => true], 'payment.failed'],
]);

test('it fails for an unknown reference', function () {
    Http::fake();

    $this->artisan('payments:simulate', ['reference' => 'pay_missing'])->assertFailed();

    Http::assertNothingSent();
});
