<?php

namespace App\Jobs;

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Middleware\VerifyPaymentWebhookSignature;
use App\Models\Payment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Plays the payment provider: sends a signed webhook for a payment to this application over HTTP.
 */
class SendSimulatedPaymentWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(
        public Payment $payment,
        public bool $succeeded = true,
    ) {}

    public function handle(): void
    {
        $this->send()->throw();
    }

    /**
     * Send the webhook now and return the application's response.
     */
    public function send(): Response
    {
        $body = json_encode([
            'id' => 'evt_'.Str::random(24),
            'type' => $this->succeeded
                ? PaymentWebhookController::TYPE_SUCCEEDED
                : PaymentWebhookController::TYPE_FAILED,
            'data' => [
                'reference' => $this->payment->provider_reference,
                'amount' => $this->payment->amount,
            ],
        ], JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();

        return Http::withHeaders([
            VerifyPaymentWebhookSignature::TIMESTAMP_HEADER => (string) $timestamp,
            VerifyPaymentWebhookSignature::SIGNATURE_HEADER => VerifyPaymentWebhookSignature::sign($body, $timestamp),
        ])
            ->acceptJson()
            ->withBody($body, 'application/json')
            ->post(route('webhooks.payments'));
    }
}
